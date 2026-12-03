<?php

namespace Tests\Feature;

use App\Models\Poll;
use App\Models\PollResponse;
use Tests\TestCase;

class SubmissionTest extends TestCase
{
    private function scenario(array $linkAttributes = []): array
    {
        $this->freezeTime(); // длительность считается по серверному времени
        $poll = $this->makePoll([], [
            ['type' => 'single', 'text' => 'Ваш любимый цвет?', 'options' => ['Красный', 'Зелёный', 'Синий']],
            ['type' => 'multiple', 'text' => 'Что вы едите?', 'options' => ['Суп', 'Салат', 'Пицца'], 'min' => 1, 'max' => 2],
            ['type' => 'scale', 'text' => 'Оценка', 'scale' => 5],
            ['type' => 'text', 'text' => 'Комментарий', 'required' => false],
        ]);

        return [$poll, $this->makeLink($poll, $linkAttributes)];
    }

    private function validAnswers(Poll $poll): array
    {
        [$single, $multiple, $scale, $text] = $poll->questions;

        return [
            $single->id => (string) $single->options[1]->id,
            $multiple->id => [(string) $multiple->options[0]->id, (string) $multiple->options[2]->id],
            $scale->id => '4',
            $text->id => '  Всё хорошо  ',
        ];
    }

    public function test_successful_submission_is_saved_with_snapshot_and_thanks_is_shown(): void
    {
        [$poll, $link] = $this->scenario();

        $response = $this->post('/'.$link->code, [
            'form_token' => $this->formToken($link, 125),
            'answers' => $this->validAnswers($poll),
        ]);

        // Post/Redirect/Get + cookie «уже прошёл»
        $response->assertRedirect('/'.$link->code)->assertCookie('poll_done_'.$link->id);
        $this->get('/'.$link->code)->assertOk()->assertSee('Спасибо за прохождение опроса');

        $saved = PollResponse::with('answers.options')->sole();
        $this->assertSame(125, $saved->duration_seconds);
        $this->assertFalse($saved->is_suspicious);
        $this->assertSame($link->id, $saved->short_link_id);
        $this->assertCount(4, $saved->answers);
        $this->assertSame('Ваш любимый цвет?', $saved->answers[0]->question_text);
        $this->assertSame('Зелёный', $saved->answers[0]->displayValue());
        $this->assertSame('Суп | Пицца', $saved->answers[1]->displayValue());
        $this->assertSame(4, $saved->answers[2]->value_int);
        $this->assertSame('Всё хорошо', $saved->answers[3]->value_text);
        $this->assertSame(1, $link->fresh()->responses_count);
    }

    public function test_option_from_another_question_or_poll_is_a_validation_error(): void
    {
        [$poll, $link] = $this->scenario();
        $otherPoll = $this->makePoll(['title' => 'Чужой']);
        $answers = $this->validAnswers($poll);

        // Вариант из другого вопроса этого же опроса
        $answers[$poll->questions[0]->id] = (string) $poll->questions[1]->options[0]->id;
        $this->post('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => $answers])
            ->assertSessionHasErrors('answers.'.$poll->questions[0]->id);

        // Вариант из другого опроса (JSON-запрос получает 422, а не 500)
        $answers[$poll->questions[0]->id] = (string) $otherPoll->questions[0]->options[0]->id;
        $this->postJson('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => $answers])
            ->assertStatus(422)
            ->assertJsonValidationErrors('answers.'.$poll->questions[0]->id);

        $this->assertDatabaseCount('responses', 0);
    }

    public function test_nonexistent_question_in_request_is_a_validation_error_not_500(): void
    {
        [$poll, $link] = $this->scenario();
        $answers = $this->validAnswers($poll) + [999999 => '1'];

        $this->postJson('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => $answers])
            ->assertStatus(422)
            ->assertJsonValidationErrors('answers');

        $this->post('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => 'not-an-array'])
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('responses', 0);
    }

    public function test_answers_are_validated_by_type_on_server(): void
    {
        [$poll, $link] = $this->scenario();
        [$single, $multiple, $scale, $text] = $poll->questions;

        $answers = $this->validAnswers($poll);
        $answers[$multiple->id] = array_map('strval', $multiple->options->pluck('id')->all()); // 3 > max 2
        $answers[$scale->id] = '6';
        $answers[$text->id] = str_repeat('а', 501);
        unset($answers[$single->id]); // обязательный пропущен

        $this->post('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => $answers])
            ->assertSessionHasErrors([
                'answers.'.$single->id,
                'answers.'.$multiple->id,
                'answers.'.$scale->id,
                'answers.'.$text->id,
            ]);

        // Повторяющиеся варианты
        $answers = $this->validAnswers($poll);
        $id = (string) $multiple->options[0]->id;
        $answers[$multiple->id] = [$id, $id];
        $this->post('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => $answers])
            ->assertSessionHasErrors('answers.'.$multiple->id);

        // Необязательный текст можно оставить пустым (пробелы обрезаются)
        $answers = $this->validAnswers($poll);
        $answers[$text->id] = '   ';
        $this->post('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => $answers])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, PollResponse::sole()->answers()->count());
    }

    public function test_validation_error_returns_form_with_saved_answers(): void
    {
        [$poll, $link] = $this->scenario();
        $answers = $this->validAnswers($poll);
        $answers[$poll->questions[2]->id] = '99';

        $this->from('/'.$link->code)
            ->post('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => $answers])
            ->assertRedirect('/'.$link->code);

        $this->get('/'.$link->code)
            ->assertOk()
            ->assertSee('Значение должно быть целым числом от 1 до 5')
            ->assertSee('Всё хорошо');
    }

    public function test_link_limit_is_never_exceeded(): void
    {
        [$poll, $link] = $this->scenario(['max_responses' => 1]);
        $firstToken = $this->formToken($link);
        $secondToken = $this->formToken($link); // второй браузер открыл форму одновременно

        $this->post('/'.$link->code, ['form_token' => $firstToken, 'answers' => $this->validAnswers($poll)])
            ->assertRedirect('/'.$link->code);

        $this->post('/'.$link->code, ['form_token' => $secondToken, 'answers' => $this->validAnswers($poll)])
            ->assertForbidden()
            ->assertSee('Лимит прохождений исчерпан');

        $this->assertDatabaseCount('responses', 1);
        $this->assertSame(1, $link->fresh()->responses_count);
    }

    public function test_same_browser_cannot_submit_twice(): void
    {
        [$poll, $link] = $this->scenario();
        $token = $this->formToken($link);

        $this->post('/'.$link->code, ['form_token' => $token, 'answers' => $this->validAnswers($poll)]);

        // Повторная отправка той же формы (двойной клик / F5) — без новой записи
        $this->post('/'.$link->code, ['form_token' => $token, 'answers' => $this->validAnswers($poll)])
            ->assertRedirect('/'.$link->code);

        // Браузер с cookie прохождения: новый токен не помогает
        $this->withCookie('poll_done_'.$link->id, '1')
            ->post('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => $this->validAnswers($poll)])
            ->assertRedirect('/'.$link->code);

        $this->assertDatabaseCount('responses', 1);
    }

    public function test_fast_submission_is_marked_suspicious(): void
    {
        [$poll, $link] = $this->scenario();
        // Порог варианта 7: 2 с × 4 вопроса = 8 с
        $this->post('/'.$link->code, ['form_token' => $this->formToken($link, 5), 'answers' => $this->validAnswers($poll)]);
        $this->post('/'.$link->code, ['form_token' => $this->formToken($link, 8), 'answers' => $this->validAnswers($poll)]);

        $flags = PollResponse::orderBy('id')->pluck('is_suspicious')->all();
        $this->assertSame([true, false], $flags);
    }

    public function test_more_than_10_submissions_per_minute_from_one_ip_get_429(): void
    {
        [, $link] = $this->scenario();

        for ($i = 0; $i < 10; $i++) {
            $this->post('/'.$link->code, ['form_token' => 'x', 'answers' => []])->assertStatus(302);
        }

        $this->post('/'.$link->code, ['form_token' => 'x', 'answers' => []])->assertStatus(429);
    }

    public function test_submission_to_closed_poll_is_rejected(): void
    {
        [$poll, $link] = $this->scenario();
        $poll->status = Poll::CLOSED;
        $poll->save();

        $this->post('/'.$link->code, ['form_token' => $this->formToken($link), 'answers' => $this->validAnswers($poll)])
            ->assertForbidden();
        $this->assertDatabaseCount('responses', 0);
    }
}
