<?php

namespace Tests\Feature;

use App\Models\Poll;
use Tests\TestCase;

/** Каждая строка таблицы из п. 5 и порядок проверок. */
class PublicAccessTest extends TestCase
{
    public function test_unknown_code_returns_404(): void
    {
        $this->get('/0123456789ab')->assertNotFound();
        $this->get('/not-a-valid-code')->assertNotFound();
    }

    public function test_draft_poll_returns_404_even_if_link_is_deleted(): void
    {
        $poll = $this->makePoll(['status' => Poll::DRAFT]);
        $link = $this->makeLink($poll);
        $this->get('/'.$link->code)->assertNotFound();

        $link->delete();
        $this->get('/'.$link->code)->assertNotFound(); // строка 1 проверяется раньше строки 2
    }

    public function test_deleted_link_returns_410(): void
    {
        $link = $this->makeLink($this->makePoll());
        $link->delete();

        $this->get('/'.$link->code)->assertStatus(410)->assertSee('Опрос больше не доступен');
    }

    public function test_deleted_poll_returns_410_before_other_checks(): void
    {
        $poll = $this->makePoll(['status' => Poll::CLOSED]);
        $link = $this->makeLink($poll, ['is_active' => false]);
        $poll->delete();

        $this->get('/'.$link->code)->assertStatus(410)->assertSee('Опрос больше не доступен');
    }

    public function test_inactive_link_returns_403(): void
    {
        $link = $this->makeLink($this->makePoll(), ['is_active' => false]);

        $this->get('/'.$link->code)->assertForbidden()->assertSee('Ссылка недействительна');
    }

    public function test_expired_link_returns_403_before_closed_poll_check(): void
    {
        $poll = $this->makePoll(['status' => Poll::CLOSED]);
        $link = $this->makeLink($poll, ['expires_at' => now()->subMinute()]);

        $this->get('/'.$link->code)->assertForbidden()->assertSee('Ссылка недействительна');
    }

    public function test_closed_poll_returns_403(): void
    {
        $link = $this->makeLink($this->makePoll(['status' => Poll::CLOSED]));

        $this->get('/'.$link->code)->assertForbidden()->assertSee('Опрос не проводится');
    }

    public function test_poll_outside_period_returns_403_and_shows_start_time(): void
    {
        // 2027-05-10 06:00 UTC = 12:00 в Asia/Bishkek
        $future = $this->makePoll(['starts_at' => '2027-05-10 06:00:00']);
        $this->travelTo('2027-05-01 00:00:00');
        $this->get('/'.$this->makeLink($future)->code)
            ->assertForbidden()
            ->assertSee('Опрос не проводится')
            ->assertSee('10.05.2027 12:00');

        $ended = $this->makePoll(['title' => 'Прошедший', 'ends_at' => '2027-04-01 00:00:00']);
        $this->get('/'.$this->makeLink($ended)->code)->assertForbidden()->assertSee('Опрос не проводится');
    }

    public function test_exhausted_limit_returns_403_after_period_check(): void
    {
        $link = $this->makeLink($this->makePoll(), ['max_responses' => 1, 'responses_count' => 1]);
        $this->get('/'.$link->code)->assertForbidden()->assertSee('Лимит прохождений исчерпан');

        $closedLink = $this->makeLink($this->makePoll(['status' => Poll::CLOSED]), ['max_responses' => 1, 'responses_count' => 1]);
        $this->get('/'.$closedLink->code)->assertForbidden()->assertSee('Опрос не проводится');
    }

    public function test_browser_that_already_completed_sees_message_with_200(): void
    {
        $link = $this->makeLink($this->makePoll());

        $this->withCookie('poll_done_'.$link->id, '1')
            ->get('/'.$link->code)
            ->assertOk()
            ->assertSee('Вы уже прошли этот опрос')
            ->assertDontSee('Завершить опрос');
    }

    public function test_already_completed_is_checked_after_limit(): void
    {
        $link = $this->makeLink($this->makePoll(), ['max_responses' => 1, 'responses_count' => 1]);

        $this->withCookie('poll_done_'.$link->id, '1')->get('/'.$link->code)->assertForbidden();
    }

    public function test_form_is_shown_and_repeated_opens_within_30_minutes_are_not_counted(): void
    {
        $poll = $this->makePoll();
        $link = $this->makeLink($poll);

        $first = $this->get('/'.$link->code);
        $first->assertOk()
            ->assertSee('Тестовый опрос')
            ->assertSee('Образование')
            ->assertSee('Завершить опрос')
            ->assertSee('Ваш любимый цвет?')
            ->assertCookie('poll_seen_'.$link->id);
        $this->assertSame(1, $link->fresh()->visits_count);

        // Другой браузер (без cookie) — учитывается
        $this->get('/'.$link->code)->assertOk();
        $this->assertSame(2, $link->fresh()->visits_count);

        // Тот же браузер (cookie из ответа) — повторное открытие не учитывается
        $this->withCookie('poll_seen_'.$link->id, '1')->get('/'.$link->code)->assertOk();
        $this->assertSame(2, $link->fresh()->visits_count);
    }
}
