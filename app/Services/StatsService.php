<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\Question;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;


class StatsService
{
    public function build(Poll $poll, array $filters = []): array
    {
        $questions = $poll->questions()->with('options')->get();

        $total = $this->responses($poll, $filters)->count();

        $answered = $this->answers($poll, $filters)
            ->select('a.question_id', DB::raw('COUNT(*) AS cnt'))
            ->groupBy('a.question_id')
            ->pluck('cnt', 'question_id');

        $optionCounts = $this->answers($poll, $filters)
            ->join('answer_options as ao', 'ao.answer_id', '=', 'a.id')
            ->select('ao.option_id', DB::raw('COUNT(*) AS cnt'))
            ->groupBy('ao.option_id')
            ->pluck('cnt', 'option_id');

        $scaleRows = $this->answers($poll, $filters)
            ->whereNotNull('a.value_int')
            ->select('a.question_id', 'a.value_int', DB::raw('COUNT(*) AS cnt'))
            ->groupBy('a.question_id', 'a.value_int')
            ->get()
            ->groupBy('question_id');

        $latestTexts = $this->latestTexts($poll, $filters, $questions);

        $result = [];
        foreach ($questions as $question) {
            $count = (int) ($answered[$question->id] ?? 0);
            $item = [
                'id' => $question->id,
                'type' => $question->type,
                'text' => $question->text,
                'required' => $question->is_required,
                'answered' => $count,
                'skipped' => $question->is_required ? null : max(0, $total - $count),
            ];

            switch ($question->type) {
                case Question::SINGLE:
                    $counts = $question->options->map(fn ($o) => (int) ($optionCounts[$o->id] ?? 0))->all();
                    $percents = self::largestRemainder($counts);
                    $item['options'] = $question->options->values()->map(fn ($o, $i) => [
                        'id' => $o->id, 'text' => $o->text, 'count' => $counts[$i], 'percent' => $percents[$i],
                    ])->all();
                    break;

                case Question::MULTIPLE:
                    $item['options'] = [];
                    foreach ($question->options as $option) {
                        $c = (int) ($optionCounts[$option->id] ?? 0);
                        $item['options'][] = [
                            'id' => $option->id,
                            'text' => $option->text,
                            'count' => $c,
                            'percent' => $count > 0 ? (int) round($c * 100 / $count) : 0,
                        ];
                    }
                    break;

                case Question::SCALE:
                    $distribution = [];
                    for ($v = 1; $v <= $question->scale_max; $v++) {
                        $distribution[(string) $v] = 0;
                    }
                    foreach ($scaleRows->get($question->id, collect()) as $row) {
                        $distribution[(string) $row->value_int] = (int) $row->cnt;
                    }
                    $item['average'] = self::average($distribution);
                    $item['median'] = self::median($distribution);
                    $item['distribution'] = $distribution;
                    break;

                case Question::TEXT:
                    $item['latest'] = $latestTexts->get($question->id, collect())->pluck('value_text')->all();
                    break;
            }

            $result[] = $item;
        }

        return ['total' => $total, 'questions' => $result];
    }

    public function toApi(Poll $poll, array $filters = []): array
    {
        $stats = $this->build($poll, $filters);

        return [
            'poll' => [
                'id' => $poll->id,
                'title' => $poll->title,
                'status' => $poll->status,
                'responses_count' => $stats['total'],
            ],
            'questions' => array_map(function (array $q) {
                $item = ['id' => $q['id'], 'type' => $q['type'], 'text' => $q['text'], 'answered' => $q['answered']];
                if (isset($q['options'])) {
                    $item['options'] = $q['options'];
                }
                if ($q['type'] === Question::SCALE) {
                    $item['average'] = $q['average'];
                    $item['median'] = $q['median'];
                    $item['distribution'] = (object) $q['distribution'];
                }
                if ($q['type'] === Question::TEXT) {
                    $item['latest'] = $q['latest'];
                }

                return $item;
            }, $stats['questions']),
        ];
    }

    /**
     *
     * @param  int[]  $counts  в порядке вариантов
     * @return int[]
     */
    public static function largestRemainder(array $counts): array
    {
        $counts = array_values($counts);
        $total = array_sum($counts);
        if ($total === 0) {
            return array_fill(0, count($counts), 0);
        }

        $percents = [];
        $remainders = [];
        foreach ($counts as $i => $count) {
            $percents[$i] = intdiv($count * 100, $total);
            $remainders[$i] = ($count * 100) % $total; // целочисленный остаток — без ошибок float
        }

        $left = 100 - array_sum($percents);
        $order = array_keys($remainders);
        usort($order, fn ($a, $b) => [$remainders[$b], $a] <=> [$remainders[$a], $b]);

        for ($k = 0; $k < $left; $k++) {
            $percents[$order[$k]]++;
        }

        return $percents;
    }

    public static function average(array $distribution): ?float
    {
        $n = array_sum($distribution);
        if ($n === 0) {
            return null;
        }
        $sum = 0;
        foreach ($distribution as $value => $count) {
            $sum += (int) $value * $count;
        }

        return round($sum / $n, 2);
    }

    public static function median(array $distribution): int|float|null
    {
        $n = array_sum($distribution);
        if ($n === 0) {
            return null;
        }

        $valueAt = function (int $position) use ($distribution): int {
            $seen = 0;
            foreach ($distribution as $value => $count) {
                $seen += $count;
                if ($seen >= $position) {
                    return (int) $value;
                }
            }

            return 0;
        };

        if ($n % 2 === 1) {
            return $valueAt(intdiv($n + 1, 2));
        }
        $median = ($valueAt($n / 2) + $valueAt($n / 2 + 1)) / 2;

        return $median == (int) $median ? (int) $median : $median;
    }

    private function responses(Poll $poll, array $filters): Builder
    {
        $query = DB::table('responses as r')
            ->where('r.poll_id', $poll->id)
            ->where('r.is_excluded', false);

        return ResponseFilter::apply($query, $filters, 'r');
    }

    private function answers(Poll $poll, array $filters): Builder
    {
        return $this->responses($poll, $filters)->join('answers as a', 'a.response_id', '=', 'r.id');
    }

    private function latestTexts(Poll $poll, array $filters, $questions)
    {
        $ids = $questions->where('type', Question::TEXT)->pluck('id')->all();

        $ranked = $this->answers($poll, $filters)
            ->whereIn('a.question_id', $ids)
            ->whereNotNull('a.value_text')
            ->select('a.question_id', 'a.value_text', DB::raw(
                'ROW_NUMBER() OVER (PARTITION BY a.question_id ORDER BY r.submitted_at DESC, a.id DESC) AS rn'
            ));

        return DB::query()->fromSub($ranked, 't')
            ->where('rn', '<=', 10)
            ->orderBy('question_id')->orderBy('rn')
            ->get()
            ->groupBy('question_id');
    }
}
