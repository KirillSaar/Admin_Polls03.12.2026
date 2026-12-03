<?php

namespace App\Console\Commands;

use App\Models\Poll;
use App\Models\Question;
use App\Services\ShortLinkService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;


class FakeResponses extends Command
{
    protected $signature = 'polls:fake-responses {poll : ID опроса} {count : Количество прохождений}';

    protected $description = 'Сгенерировать случайные корректные прохождения опроса';

    private const USER_AGENTS = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148',
        'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
        'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36',
    ];

    private const TEXTS = [
        'Всё понравилось', 'Хотелось бы больше практики', 'Нормально', 'Есть что улучшить',
        'Отлично!', 'Мало времени на задания', 'Спасибо', 'Без комментариев',
    ];

    public function handle(ShortLinkService $links): int
    {
        $poll = Poll::withTrashed()->with('questions.options')->find($this->argument('poll'));
        if ($poll === null) {
            $this->error('Опрос не найден.');

            return self::FAILURE;
        }
        if ($poll->questions->isEmpty()) {
            $this->error('В опросе нет вопросов.');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->argument('count'));
        $link = $poll->shortLinks()->withTrashed()->first()
            ?? $links->create($poll, ['name' => 'Сгенерированные ответы']);

        $threshold = config('polls.suspicious_seconds_per_question') * $poll->questions->count();
        $bar = $this->output->createProgressBar($count);
        $chunk = 500;

        for ($done = 0; $done < $count; $done += $chunk) {
            $size = min($chunk, $count - $done);

            DB::transaction(function () use ($poll, $link, $size, $threshold) {
                $now = now();
                $rows = [];
                for ($k = 0; $k < $size; $k++) {
                    $submitted = $now->copy()->subSeconds(random_int(0, 30 * 24 * 3600));
                    $duration = random_int(3, 600);
                    $rows[] = [
                        'poll_id' => $poll->id,
                        'short_link_id' => $link->id,
                        'ip' => '10.0.'.random_int(0, 255).'.'.random_int(1, 254),
                        'user_agent' => self::USER_AGENTS[array_rand(self::USER_AGENTS)],
                        'started_at' => $submitted->copy()->subSeconds($duration),
                        'submitted_at' => $submitted,
                        'duration_seconds' => $duration,
                        'is_suspicious' => $duration < $threshold,
                        'is_excluded' => false,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                $lastResponseId = (int) DB::table('responses')->max('id');
                DB::table('responses')->insert($rows);
                $responseIds = DB::table('responses')->where('id', '>', $lastResponseId)->orderBy('id')->pluck('id');

                $answers = [];
                $chosen = []; 
                foreach ($responseIds as $responseId) {
                    foreach ($poll->questions as $question) {
                        if (! $question->is_required && random_int(1, 100) <= 20) {
                            continue; 
                        }
                        [$answer, $options] = $this->randomAnswer($question);
                        $answer['response_id'] = $responseId;
                        $answers[] = $answer;
                        $chosen[] = $options;
                    }
                }

                foreach (array_chunk(array_keys($answers), 1000) as $keys) {
                    $lastAnswerId = (int) DB::table('answers')->max('id');
                    DB::table('answers')->insert(array_map(fn ($i) => $answers[$i], $keys));
                    $answerIds = DB::table('answers')->where('id', '>', $lastAnswerId)->orderBy('id')->pluck('id')->all();

                    $optionRows = [];
                    foreach ($keys as $n => $i) {
                        foreach ($chosen[$i] as [$optionId, $text]) {
                            $optionRows[] = ['answer_id' => $answerIds[$n], 'option_id' => $optionId, 'option_text' => $text];
                        }
                    }
                    foreach (array_chunk($optionRows, 2000) as $part) {
                        DB::table('answer_options')->insert($part);
                    }
                }

                DB::table('short_links')->where('id', $link->id)->increment('responses_count', $size);
            });

            $bar->advance($size);
        }

        $bar->finish();
        $this->newLine();
        $this->info("Создано прохождений: {$count} (ссылка {$link->code}).");

        return self::SUCCESS;
    }

    /** @return array{0: array, 1: array<int, array{0:int,1:string}>} */
    private function randomAnswer(Question $question): array
    {
        $answer = [
            'question_id' => $question->id,
            'question_text' => $question->text,
            'value_int' => null,
            'value_text' => null,
        ];
        $options = [];

        switch ($question->type) {
            case Question::SINGLE:
                $option = $question->options->random();
                $options[] = [$option->id, $option->text];
                break;
            case Question::MULTIPLE:
                $n = random_int($question->min_choices, $question->max_choices);
                foreach ($question->options->random($n) as $option) {
                    $options[] = [$option->id, $option->text];
                }
                break;
            case Question::SCALE:
                $answer['value_int'] = random_int(1, $question->scale_max);
                break;
            case Question::TEXT:
                $answer['value_text'] = self::TEXTS[array_rand(self::TEXTS)];
                break;
        }

        return [$answer, $options];
    }
}
