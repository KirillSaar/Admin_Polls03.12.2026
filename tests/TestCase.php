<?php

namespace Tests;

use App\Models\Category;
use App\Models\FormToken;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Models\ShortLink;
use App\Models\User;
use App\Services\ShortLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::where('login', 'admin')->first() ?? User::forceCreate([
            'name' => 'Администратор', 'login' => 'admin', 'password' => 'toor', 'role' => User::ROLE_ADMIN,
        ]);
    }

    protected function analyst(): User
    {
        return User::where('login', 'analyst')->first() ?? User::forceCreate([
            'name' => 'Аналитик', 'login' => 'analyst', 'password' => 'an@lyst-2026', 'role' => User::ROLE_ANALYST,
        ]);
    }

    protected function category(string $title = 'Образование'): Category
    {
        return Category::where('title_key', Category::normalize($title))->first()
            ?? Category::create(['title' => $title]);
    }

    /**
     * Опрос с вопросами. Формат вопроса:
     * ['type' => 'single', 'text' => '...', 'required' => true, 'options' => [...], 'min' => 1, 'max' => 2, 'scale' => 5]
     */
    protected function makePoll(array $attributes = [], ?array $questions = null): Poll
    {
        $questions ??= [
            ['type' => 'single', 'text' => 'Ваш любимый цвет?', 'options' => ['Красный', 'Зелёный', 'Синий']],
            ['type' => 'text', 'text' => 'Комментарий', 'required' => false],
        ];

        $poll = new Poll(array_merge([
            'title' => 'Тестовый опрос',
            'description' => 'Описание опроса',
            'category_id' => $this->category()->id,
        ], Arr::except($attributes, ['status'])));
        $poll->status = $attributes['status'] ?? Poll::PUBLISHED;
        $poll->save();

        foreach ($questions as $i => $q) {
            $question = $poll->questions()->create([
                'type' => $q['type'],
                'text' => $q['text'],
                'is_required' => $q['required'] ?? true,
                'position' => $i + 1,
                'min_choices' => $q['type'] === 'multiple' ? ($q['min'] ?? 1) : null,
                'max_choices' => $q['type'] === 'multiple' ? ($q['max'] ?? 2) : null,
                'scale_max' => $q['type'] === 'scale' ? ($q['scale'] ?? 5) : null,
            ]);
            foreach ($q['options'] ?? [] as $j => $text) {
                $question->options()->create(['text' => $text, 'position' => $j + 1]);
            }
        }

        return $poll->load('questions.options');
    }

    /** Ссылка; дополнительные поля (is_active, expires_at, счётчики) выставляются напрямую. */
    protected function makeLink(Poll $poll, array $attributes = []): ShortLink
    {
        $link = app(ShortLinkService::class)->create($poll, [
            'name' => $attributes['name'] ?? 'Тестовая ссылка',
            'max_responses' => $attributes['max_responses'] ?? null,
        ]);

        $extra = Arr::except($attributes, ['name', 'max_responses']);
        if ($extra !== []) {
            $link->forceFill($extra)->saveQuietly();
        }

        return $link->fresh();
    }

    /** Токен формы, «выданный» $secondsAgo секунд назад. */
    protected function formToken(ShortLink $link, int $secondsAgo = 120): string
    {
        return FormToken::create([
            'short_link_id' => $link->id,
            'token' => Str::random(40),
            'issued_at' => now()->subSeconds($secondsAgo),
        ])->token;
    }

    /**
     * Прохождение напрямую в БД (со снимком текстов).
     * $answers: [question_id => [option ids] | int (scale) | string (text)]
     */
    protected function addResponse(Poll $poll, ShortLink $link, array $answers, array $attributes = []): PollResponse
    {
        $poll->loadMissing('questions.options');

        $response = PollResponse::create(array_merge([
            'poll_id' => $poll->id,
            'short_link_id' => $link->id,
            'ip' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'started_at' => now()->subMinutes(2),
            'submitted_at' => now(),
            'duration_seconds' => 120,
            'is_suspicious' => false,
        ], Arr::except($attributes, ['is_excluded'])));

        if (! empty($attributes['is_excluded'])) {
            $response->forceFill(['is_excluded' => true])->saveQuietly();
        }

        foreach ($answers as $questionId => $value) {
            $question = $poll->questions->firstWhere('id', $questionId);
            $answer = $response->answers()->create([
                'question_id' => $questionId,
                'question_text' => $question->text,
                'value_int' => $question->type === 'scale' ? $value : null,
                'value_text' => $question->type === 'text' ? $value : null,
            ]);
            if ($question->hasOptions()) {
                foreach ((array) $value as $optionId) {
                    $answer->options()->create([
                        'option_id' => $optionId,
                        'option_text' => $question->options->firstWhere('id', $optionId)->text,
                    ]);
                }
            }
        }

        DB::table('short_links')->where('id', $link->id)->increment('responses_count');

        return $response;
    }

    /** Корректные данные формы создания опроса. */
    protected function pollPayload(array $override = []): array
    {
        return array_merge([
            'title' => 'Новый опрос',
            'description' => 'Описание нового опроса',
            'category_id' => $this->category()->id,
            'starts_at' => null,
            'ends_at' => null,
            'questions' => [
                ['type' => 'single', 'text' => 'Один вариант?', 'is_required' => '1',
                    'options' => [['text' => 'Да'], ['text' => 'Нет'], ['text' => 'Не знаю']]],
                ['type' => 'multiple', 'text' => 'Несколько вариантов?', 'is_required' => '1', 'min_choices' => 1, 'max_choices' => 2,
                    'options' => [['text' => 'A'], ['text' => 'B'], ['text' => 'C']]],
                ['type' => 'scale', 'text' => 'Оцените от 1 до 10', 'is_required' => '1', 'scale_max' => 10],
                ['type' => 'text', 'text' => 'Ваш комментарий', 'is_required' => '0'],
            ],
        ], $override);
    }

    /** Данные формы редактирования, построенные из сохранённого опроса. */
    protected function payloadFromPoll(Poll $poll): array
    {
        $poll->load('questions.options');

        return [
            'title' => $poll->title,
            'description' => $poll->description,
            'category_id' => $poll->category_id,
            'starts_at' => null,
            'ends_at' => null,
            'questions' => $poll->questions->map(fn ($q) => $q->toFormArray())->all(),
        ];
    }
}
