<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\Question;
use Illuminate\Validation\ValidationException;


class PollEditGuard
{
    /** @param array<int, array> $questions вопросы из запроса (в порядке формы) */
    public function check(Poll $poll, string $mode, array $data, array $questions): void
    {
        $errors = [];
        $existing = $poll->questions->keyBy('id');

        if ($mode === Poll::EDIT_FULL) {
            $this->checkOwnership($existing, $questions, $errors);
            $this->fail($errors);

            return;
        }

        $requestIds = [];
        foreach ($questions as $i => $q) {
            $id = isset($q['id']) ? (int) $q['id'] : 0;
            if ($id === 0 || ! $existing->has($id)) {
                $errors["questions.$i"] = 'Нельзя добавлять вопросы в опубликованный или закрытый опрос.';

                continue;
            }
            $requestIds[] = $id;
            $this->checkQuestionLocked($existing[$id], $q, $i, $errors);
        }

        $missing = array_diff($existing->keys()->all(), $requestIds);
        if ($missing !== []) {
            $errors['questions'] = 'Нельзя удалять вопросы из опубликованного или закрытого опроса.';
        }
        if (count($requestIds) !== count(array_unique($requestIds))) {
            $errors['questions'] = 'Вопрос указан несколько раз.';
        }

        if ($mode === Poll::EDIT_ANSWERED) {
            if ((int) ($data['category_id'] ?? 0) !== $poll->category_id) {
                $errors['category_id'] = 'Нельзя менять категорию опроса, на который уже есть ответы.';
            }
            if ($errors === [] && $requestIds !== $existing->keys()->all()) {
                $errors['questions'] = 'Нельзя менять порядок вопросов, если на опрос уже есть ответы.';
            }
        }

        $this->fail($errors);
    }

    private function checkQuestionLocked(Question $question, array $q, int $i, array &$errors): void
    {
        $denied = 'Нельзя менять тип и параметры вопроса после публикации.';

        if (($q['type'] ?? null) !== $question->type) {
            $errors["questions.$i.type"] = $denied;
        }
        if ((bool) ($q['is_required'] ?? true) !== $question->is_required) {
            $errors["questions.$i.is_required"] = 'Нельзя менять признак обязательности после публикации.';
        }
        if ($question->type === Question::MULTIPLE) {
            if ((int) ($q['min_choices'] ?? 0) !== $question->min_choices
                || (int) ($q['max_choices'] ?? 0) !== $question->max_choices) {
                $errors["questions.$i.max_choices"] = $denied;
            }
        }
        if ($question->type === Question::SCALE && (int) ($q['scale_max'] ?? 0) !== $question->scale_max) {
            $errors["questions.$i.scale_max"] = $denied;
        }

        $existingOptionIds = $question->options->pluck('id')->sort()->values()->all();
        $requestOptionIds = collect($q['options'] ?? [])
            ->map(fn ($o) => (int) ($o['id'] ?? 0))
            ->sort()->values()->all();
        if ($existingOptionIds !== $requestOptionIds) {
            $errors["questions.$i.options"] = 'Нельзя добавлять и удалять варианты ответа после публикации.';
        }
    }

    private function checkOwnership($existing, array $questions, array &$errors): void
    {
        foreach ($questions as $i => $q) {
            $id = isset($q['id']) ? (int) $q['id'] : 0;
            $question = $id ? $existing->get($id) : null;
            if ($id && ! $question) {
                $errors["questions.$i"] = 'Вопрос не принадлежит этому опросу.';

                continue;
            }
            $optionIds = $question ? $question->options->pluck('id')->all() : [];
            foreach ($q['options'] ?? [] as $j => $o) {
                $optionId = isset($o['id']) ? (int) $o['id'] : 0;
                if ($optionId && ! in_array($optionId, $optionIds, true)) {
                    $errors["questions.$i.options.$j.text"] = 'Вариант не принадлежит этому вопросу.';
                }
            }
        }
    }

    private function fail(array $errors): void
    {
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
