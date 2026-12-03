<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\Question;
use App\Models\User;
use App\Support\Tz;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PollService
{
    public function __construct(private PollEditGuard $guard) {}

    public function create(array $data, User $author): Poll
    {
        return DB::transaction(function () use ($data, $author) {
            $poll = new Poll($this->pollAttributes($data, true));
            $poll->status = Poll::DRAFT;
            $poll->created_by = $author->id;
            $poll->save();

            foreach (array_values($data['questions']) as $i => $q) {
                $question = $poll->questions()->create($this->questionAttributes($q, $i + 1));
                $this->syncOptions($question, $question->hasOptions() ? array_values($q['options'] ?? []) : []);
            }

            return $poll;
        });
    }

    public function update(Poll $poll, array $data): Poll
    {
        return DB::transaction(function () use ($poll, $data) {
            $poll = Poll::whereKey($poll->id)->lockForUpdate()->firstOrFail();
            $poll->load('questions.options');

            $mode = $poll->editMode();
            $questions = array_values($data['questions']);
            $this->guard->check($poll, $mode, $data, $questions);

            $poll->fill($this->pollAttributes($data, $mode !== Poll::EDIT_ANSWERED));
            $poll->save();

            if ($mode === Poll::EDIT_FULL) {
                $this->syncAllQuestions($poll, $questions);
            } else {
                $this->updateTexts($poll, $questions, $mode === Poll::EDIT_LOCKED);
            }

            return $poll;
        });
    }

    public function copy(Poll $source): Poll
    {
        return DB::transaction(function () use ($source) {
            $source->loadMissing('questions.options');

            $copy = new Poll([
                'title' => $this->copyTitle($source->title),
                'description' => $source->description,
                'category_id' => $source->category_id,
                'starts_at' => $source->starts_at,
                'ends_at' => $source->ends_at,
            ]);
            $copy->status = Poll::DRAFT;
            $copy->created_by = auth()->id();
            $copy->save();

            foreach ($source->questions as $question) {
                $newQuestion = $copy->questions()->create($question->only([
                    'type', 'text', 'is_required', 'position', 'min_choices', 'max_choices', 'scale_max',
                ]));
                foreach ($question->options as $option) {
                    $newQuestion->options()->create($option->only(['text', 'position']));
                }
            }

            return $copy;
        });
    }

    public function copyTitle(string $title): string
    {
        $make = function (string $suffix) use ($title) {
            return mb_substr($title, 0, 255 - mb_strlen($suffix)).$suffix;
        };

        $candidate = $make(' (копия)');
        $n = 2;
        while (Poll::withTrashed()->where('title', $candidate)->exists()) {
            $candidate = $make(" (копия $n)");
            $n++;
        }

        return $candidate;
    }

    public function changeStatus(Poll $poll, string $target): Poll
    {
        $poll->loadMissing('questions.options');
        $error = null;

        if ($target === Poll::PUBLISHED && in_array($poll->status, [Poll::DRAFT, Poll::CLOSED], true)) {
            if ($poll->status === Poll::CLOSED && $poll->hasEnded(now())) {
                $error = 'Нельзя опубликовать снова: дата окончания уже наступила.';
            } else {
                $ruleErrors = QuestionRules::errors($poll->questions->map->toFormArray()->all());
                if ($ruleErrors !== []) {
                    $error = 'Опрос нельзя опубликовать: '.implode(' ', array_unique($ruleErrors));
                }
            }
        } elseif ($target === Poll::CLOSED && $poll->status === Poll::PUBLISHED) {
        } else {
            $error = 'Недопустимый переход статуса.';
        }

        if ($error !== null) {
            throw ValidationException::withMessages(['status' => $error]);
        }

        $poll->status = $target;
        $poll->save();

        return $poll;
    }

    private function pollAttributes(array $data, bool $withCategory): array
    {
        $attributes = [
            'title' => $data['title'],
            'description' => $data['description'],
            'starts_at' => Tz::toUtc($data['starts_at'] ?? null),
            'ends_at' => Tz::toUtc($data['ends_at'] ?? null),
        ];
        if ($withCategory) {
            $attributes['category_id'] = (int) $data['category_id'];
        }

        return $attributes;
    }

    private function questionAttributes(array $q, int $position): array
    {
        $type = $q['type'];

        return [
            'type' => $type,
            'text' => $q['text'],
            'is_required' => (bool) ($q['is_required'] ?? true),
            'position' => $position,
            'min_choices' => $type === Question::MULTIPLE ? (int) $q['min_choices'] : null,
            'max_choices' => $type === Question::MULTIPLE ? (int) $q['max_choices'] : null,
            'scale_max' => $type === Question::SCALE ? (int) $q['scale_max'] : null,
        ];
    }

    private function syncAllQuestions(Poll $poll, array $questions): void
    {
        $existing = $poll->questions->keyBy('id');
        $keep = collect($questions)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        foreach ($existing as $id => $question) {
            if (! in_array($id, $keep, true)) {
                $question->delete();
            }
        }

        foreach ($questions as $i => $q) {
            $attributes = $this->questionAttributes($q, $i + 1);
            if (! empty($q['id'])) {
                $question = $existing[(int) $q['id']];
                $question->fill($attributes)->save();
            } else {
                $question = $poll->questions()->create($attributes);
            }
            $this->syncOptions($question, $question->hasOptions() ? array_values($q['options'] ?? []) : []);
        }
    }

    private function syncOptions(Question $question, array $options): void
    {
        $existing = $question->relationLoaded('options') ? $question->options->keyBy('id') : collect();
        $keep = collect($options)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        foreach ($existing as $id => $option) {
            if (! in_array($id, $keep, true)) {
                $option->delete();
            }
        }

        foreach ($options as $j => $o) {
            $attributes = ['text' => $o['text'], 'position' => $j + 1];
            if (! empty($o['id'])) {
                $existing[(int) $o['id']]->fill($attributes)->save();
            } else {
                $question->options()->create($attributes);
            }
        }
    }

    private function updateTexts(Poll $poll, array $questions, bool $allowReorder): void
    {
        $existing = $poll->questions->keyBy('id');

        foreach ($questions as $i => $q) {
            $question = $existing[(int) $q['id']];
            $question->text = $q['text'];
            if ($allowReorder) {
                $question->position = $i + 1;
            }
            $question->save();

            $options = $question->options->keyBy('id');
            foreach ($q['options'] ?? [] as $o) {
                $option = $options[(int) $o['id']];
                $option->text = $o['text'];
                $option->save();
            }
        }
    }
}
