<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Services\ApiTokenService;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class ApiTest extends TestCase
{
    private function token(): string
    {
        [, $plain] = app(ApiTokenService::class)->create($this->admin(), 'test');

        return $plain;
    }

    public function test_401_without_token_with_wrong_or_revoked_token(): void
    {
        $poll = $this->makePoll();
        $url = "/api/polls/{$poll->id}/stats";

        $this->getJson($url)->assertUnauthorized();
        $this->getJson($url, ['Authorization' => 'Bearer wrong-token'])->assertUnauthorized();

        [$token, $plain] = app(ApiTokenService::class)->create($this->admin(), 'revoked');
        $this->getJson($url, ['Authorization' => "Bearer $plain"])->assertOk();
        app(ApiTokenService::class)->revoke($token);
        $this->getJson($url, ['Authorization' => "Bearer $plain"])->assertUnauthorized();
    }

    public function test_response_structure_matches_specification(): void
    {
        $poll = $this->makePoll([], [
            ['type' => 'single', 'text' => 'Один вариант', 'options' => ['A', 'B', 'C']],
            ['type' => 'scale', 'text' => 'Шкала', 'scale' => 5],
        ]);
        $link = $this->makeLink($poll);
        [$single, $scale] = $poll->questions;
        $this->addResponse($poll, $link, [$single->id => [$single->options[0]->id], $scale->id => 4]);
        $this->addResponse($poll, $link, [$single->id => [$single->options[1]->id], $scale->id => 5]);

        $response = $this->getJson("/api/polls/{$poll->id}/stats", ['Authorization' => 'Bearer '.$this->token()]);

        $response->assertOk()->assertJson(fn (AssertableJson $json) => $json
            ->has('poll', fn (AssertableJson $p) => $p
                ->where('id', $poll->id)
                ->where('title', 'Тестовый опрос')
                ->where('status', 'published')
                ->where('responses_count', 2))
            ->has('questions', 2)
            ->has('questions.0', fn (AssertableJson $q) => $q
                ->where('id', $single->id)
                ->where('type', 'single')
                ->where('text', 'Один вариант')
                ->where('answered', 2)
                ->has('options', 3, fn (AssertableJson $o) => $o
                    ->where('id', $single->options[0]->id)
                    ->where('text', 'A')
                    ->where('count', 1)
                    ->where('percent', 50)))
            ->has('questions.1', fn (AssertableJson $q) => $q
                ->where('id', $scale->id)
                ->where('type', 'scale')
                ->whereType('text', 'string')
                ->where('answered', 2)
                ->where('average', 4.5)
                ->where('median', 4.5)
                ->where('distribution', ['1' => 0, '2' => 0, '3' => 0, '4' => 1, '5' => 1]))
        );

        // distribution — JSON-объект, а не массив
        $this->assertStringContainsString('"distribution":{"1":0', $response->getContent());
    }

    public function test_404_for_missing_or_deleted_poll(): void
    {
        $token = $this->token();
        $poll = $this->makePoll();
        $poll->delete();

        $this->getJson("/api/polls/{$poll->id}/stats", ['Authorization' => "Bearer $token"])->assertNotFound();
        $this->getJson('/api/polls/999999/stats', ['Authorization' => "Bearer $token"])->assertNotFound();
    }

    public function test_more_than_60_requests_per_minute_per_token_get_429(): void
    {
        $poll = $this->makePoll();
        $headers = ['Authorization' => 'Bearer '.$this->token()];

        for ($i = 0; $i < 60; $i++) {
            $this->getJson("/api/polls/{$poll->id}/stats", $headers)->assertOk();
        }
        $this->getJson("/api/polls/{$poll->id}/stats", $headers)->assertStatus(429);

        // Другой токен — свой лимит
        $this->getJson("/api/polls/{$poll->id}/stats", ['Authorization' => 'Bearer '.$this->token()])->assertOk();
    }

    public function test_token_is_shown_once_and_stored_only_as_hash(): void
    {
        $this->actingAs($this->admin());

        $response = $this->post(route('admin.tokens.store'), ['name' => 'Интеграция']);
        $plain = session('plain_token');

        $response->assertRedirect(route('admin.tokens.index'));
        $this->assertNotEmpty($plain);
        $this->assertDatabaseHas('api_tokens', ['name' => 'Интеграция', 'token_hash' => hash('sha256', $plain)]);
        $this->assertDatabaseMissing('api_tokens', ['token_hash' => $plain]);

        $this->get(route('admin.tokens.index'))->assertSee($plain);       // сразу после создания
        $this->get(route('admin.tokens.index'))->assertDontSee($plain);   // больше не показывается

        $token = ApiToken::sole();
        $this->delete(route('admin.tokens.destroy', $token))->assertSessionHas('success');
        $this->assertNotNull($token->fresh()->revoked_at);
    }
}
