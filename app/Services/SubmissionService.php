<?php

namespace App\Services;

use App\Models\FormToken;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Models\Question;
use App\Models\ShortLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubmissionService
{
    public function registerVisit(Request $request, ShortLink $link): void
    {
        $cookie = PollAccessService::seenCookie($link);
        if ($request->cookie($cookie) === '1') {
            return;
        }

        ShortLink::whereKey($link->id)->increment('visits_count');
        Cookie::queue($cookie, '1', config('polls.visit_dedupe_minutes'));
    }


    public function issueToken(ShortLink $link, ?string $previous): FormToken
    {
        if ($previous) {
            $token = FormToken::where('token', $previous)
                ->where('short_link_id', $link->id)
                ->whereNull('used_at')
                ->first();
            if ($token) {
                return $token;
            }
        }

        return FormToken::create([
            'short_link_id' => $link->id,
            'token' => Str::random(40),
            'issued_at' => now(),
        ]);
    }


    public function submit(Request $request, ShortLink $link, Poll $poll): ?PollResponse
    {
        $poll->loadMissing('questions.options');
        $answers = $this->validateAnswers($poll, $request->input('answers', []));
        $tokenValue = (string) $request->input('form_token', '');

        return DB::transaction(function () use ($request, $link, $poll, $answers, $tokenValue) {
            $lockedLink = ShortLink::whereKey($link->id)->lockForUpdate()->firstOrFail();

            $token = FormToken::where('token', $tokenValue)
                ->where('short_link_id', $link->id)
                ->lockForUpdate()
                ->first();
            if ($token === null) {
                throw ValidationException::withMessages([
                    'form_token' => 'Форма устарела. Обновите страницу и попробуйте снова.',
                ]);
            }
            if ($token->used_at !== null) {
                return null;
            }

            if ($lockedLink->isLimitReached()) {
                abort(response()->view('public.message', ['title' => 'Лимит прохождений исчерпан', 'details' => null], 403));
            }

            $now = now();
            $duration = (int) floor(abs($now->getTimestamp() - $token->issued_at->getTimestamp()));
            $threshold = config('polls.suspicious_seconds_per_question') * $poll->questions->count();

            $response = PollResponse::create([
                'poll_id' => $poll->id,
                'short_link_id' => $link->id,
                'ip' => (string) $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
                'started_at' => $token->issued_at,
                'submitted_at' => $now,
                'duration_seconds' => $duration,
                'is_suspicious' => $duration < $threshold,
            ]);

            $this->storeAnswers($response, $poll, $answers);

            $lockedLink->increment('responses_count');
            $token->used_at = $now;
            $token->save();

            return $response;
        });
    }

    /**
     * 
     *
     * @return array<int, array{options?: int[], int?: int, text?: string}> по id вопроса
     */
    public function validateAnswers(Poll $poll, mixed $input): array
    {
        $input = is_array($input) ? $input : [];
        $questions = $poll->questions->keyBy('id');
        $errors = [];
        $clean = [];

        foreach (array_keys($input) as $questionId) {
            if (! ctype_digit((string) $questionId) || ! $questions->has((int) $questionId)) {
                $errors['answers'] = 'Передан ответ на несуществующий вопрос.';
            }
        }

        foreach ($questions as $question) {
            $key = 'answers.'.$question->id;
            $raw = $input[$question->id] ?? null;
            $optionIds = $question->options->pluck('id')->all();

            switch ($question->type) {
                case Question::SINGLE:
                    if ($raw === null || $raw === '') {
                        if ($question->is_required) {
                            $errors[$key] = 'Выберите один вариант.';
                        }
                        break;
                    }
                    if (! is_scalar($raw) || ! ctype_digit((string) $raw) || ! in_array((int) $raw, $optionIds, true)) {
                        $errors[$key] = 'Выбран недопустимый вариант.';
                        break;
                    }
                    $clean[$question->id] = ['options' => [(int) $raw]];
                    break;

                case Question::MULTIPLE:
                    if ($raw === null || $raw === '' || $raw === []) {
                        if ($question->is_required) {
                            $errors[$key] = "Выберите от {$question->min_choices} до {$question->max_choices} вариантов.";
                        }
                        break;
                    }
                    if (! is_array($raw)) {
                        $errors[$key] = 'Некорректный ответ.';
                        break;
                    }
                    $ids = [];
                    foreach ($raw as $value) {
                        if (! is_scalar($value) || ! ctype_digit((string) $value) || ! in_array((int) $value, $optionIds, true)) {
                            $errors[$key] = 'Выбран недопустимый вариант.';
                            break 2;
                        }
                        $ids[] = (int) $value;
                    }
                    if (count($ids) !== count(array_unique($ids))) {
                        $errors[$key] = 'Варианты не должны повторяться.';
                        break;
                    }
                    if (count($ids) < $question->min_choices || count($ids) > $question->max_choices) {
                        $errors[$key] = "Выберите от {$question->min_choices} до {$question->max_choices} вариантов.";
                        break;
                    }
                    $clean[$question->id] = ['options' => $ids];
                    break;

                case Question::SCALE:
                    if ($raw === null || $raw === '') {
                        if ($question->is_required) {
                            $errors[$key] = 'Выберите значение шкалы.';
                        }
                        break;
                    }
                    $value = is_scalar($raw) ? filter_var($raw, FILTER_VALIDATE_INT) : false;
                    if ($value === false || $value < 1 || $value > $question->scale_max) {
                        $errors[$key] = "Значение должно быть целым числом от 1 до {$question->scale_max}.";
                        break;
                    }
                    $clean[$question->id] = ['int' => $value];
                    break;

                case Question::TEXT:
                    if ($raw !== null && ! is_string($raw)) {
                        $errors[$key] = 'Некорректный ответ.';
                        break;
                    }
                    $text = trim((string) $raw);
                    if ($text === '') {
                        if ($question->is_required) {
                            $errors[$key] = 'Введите ответ.';
                        }
                        break;
                    }
                    if (mb_strlen($text) > 500) {
                        $errors[$key] = 'Ответ не должен быть длиннее 500 символов.';
                        break;
                    }
                    $clean[$question->id] = ['text' => $text];
                    break;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    private function storeAnswers(PollResponse $response, Poll $poll, array $answers): void
    {
        foreach ($poll->questions as $question) {
            if (! isset($answers[$question->id])) {
                continue; 
            }
            $value = $answers[$question->id];

            $answer = $response->answers()->create([
                'question_id' => $question->id,
                'question_text' => $question->text,
                'value_int' => $value['int'] ?? null,
                'value_text' => $value['text'] ?? null,
            ]);

            if (isset($value['options'])) {
                $texts = $question->options->pluck('text', 'id');
                foreach ($value['options'] as $optionId) {
                    $answer->options()->create([
                        'option_id' => $optionId,
                        'option_text' => $texts[$optionId],
                    ]);
                }
            }
        }
    }
}
