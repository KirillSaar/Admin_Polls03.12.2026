<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Category;
use App\Models\Poll;
use Tests\TestCase;

class AnalystAccessTest extends TestCase
{
    public function test_analyst_gets_403_on_every_modifying_route(): void
    {
        $category = $this->category();
        $poll = $this->makePoll(['status' => Poll::DRAFT]);
        $link = $this->makeLink($poll);
        $response = $this->addResponse($poll, $link, [$poll->questions[0]->id => [$poll->questions[0]->options[0]->id]]);
        $token = new ApiToken(['name' => 'test']);
        $token->user_id = $this->admin()->id;
        $token->token_hash = ApiToken::hash('secret');
        $token->save();

        $this->actingAs($this->analyst());

        $this->get(route('admin.categories.create'))->assertForbidden();
        $this->post(route('admin.categories.store'), ['title' => 'Новая категория'])->assertForbidden();
        $this->put(route('admin.categories.update', $category), ['title' => 'Другое название'])->assertForbidden();
        $this->delete(route('admin.categories.destroy', $category))->assertForbidden();

        $this->get(route('admin.polls.create'))->assertForbidden();
        $this->get(route('admin.polls.edit', $poll))->assertForbidden();
        $this->post(route('admin.polls.store'), $this->pollPayload())->assertForbidden();
        $this->put(route('admin.polls.update', $poll), $this->payloadFromPoll($poll))->assertForbidden();
        $this->delete(route('admin.polls.destroy', $poll))->assertForbidden();
        $this->post(route('admin.polls.copy', $poll))->assertForbidden();
        $this->post(route('admin.polls.status', $poll), ['status' => 'published'])->assertForbidden();

        $this->post(route('admin.links.store', $poll), ['name' => 'Новая'])->assertForbidden();
        $this->post(route('admin.links.toggle', $link))->assertForbidden();
        $this->delete(route('admin.links.destroy', $link))->assertForbidden();

        $this->post(route('admin.responses.exclude', $response))->assertForbidden();

        $this->get(route('admin.tokens.index'))->assertForbidden();
        $this->post(route('admin.tokens.store'), ['name' => 'x'])->assertForbidden();
        $this->delete(route('admin.tokens.destroy', $token))->assertForbidden();

        // Ничего не изменилось
        $this->assertSame(1, Category::count());
        $this->assertSame(1, Poll::count());
        $this->assertSame(Poll::DRAFT, $poll->fresh()->status);
        $this->assertTrue($link->fresh()->is_active);
        $this->assertFalse($response->fresh()->is_excluded);
        $this->assertNull($token->fresh()->revoked_at);
        $this->assertDatabaseCount('short_links', 1);
    }

    public function test_analyst_can_view_polls_responses_stats_audit_and_export_csv(): void
    {
        $poll = $this->makePoll();
        $link = $this->makeLink($poll);
        $this->addResponse($poll, $link, [$poll->questions[0]->id => [$poll->questions[0]->options[1]->id]]);

        $this->actingAs($this->analyst());

        $this->get(route('admin.polls.index'))->assertOk()->assertSee('Тестовый опрос');
        $this->get(route('admin.polls.show', $poll))->assertOk()->assertDontSee('Редактировать');
        $this->get(route('admin.categories.index'))->assertOk();
        $this->get(route('admin.links.index', $poll))->assertOk()->assertDontSee('Создать ссылку');
        $this->get(route('admin.responses.index', $poll))->assertOk()->assertSee('Зелёный');
        $this->get(route('admin.stats.show', $poll))->assertOk()->assertSee('Зелёный');
        $this->get(route('admin.audit.index'))->assertOk();
        $this->get(route('admin.responses.export', $poll))->assertOk();
    }
}
