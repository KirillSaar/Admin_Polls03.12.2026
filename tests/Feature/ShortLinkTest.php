<?php

namespace Tests\Feature;

use App\Models\ShortLink;
use App\Services\ShortCodeGenerator;
use Tests\TestCase;

class ShortLinkTest extends TestCase
{
    public function test_admin_creates_link_with_variant_code_format_and_flash_notice(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll();

        $response = $this->post(route('admin.links.store', $poll), [
            'name' => 'Рассылка в Telegram',
            'max_responses' => 100,
            'expires_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        ]);

        $link = ShortLink::sole();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{12}$/', $link->code);
        $response->assertSessionHas('link_created', url('/'.$link->code));

        // Уведомление показывается один раз и исчезает после обновления
        $this->get(route('admin.links.index', $poll))->assertSee('Короткая ссылка создана')->assertSee($link->code);
        $this->get(route('admin.links.index', $poll))->assertDontSee('Короткая ссылка создана');
    }

    public function test_link_fields_are_validated(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll();

        $this->post(route('admin.links.store', $poll), [
            'name' => str_repeat('я', 65),
            'max_responses' => 0,
            'expires_at' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors(['name', 'max_responses', 'expires_at']);

        $this->assertDatabaseCount('short_links', 0);
    }

    public function test_code_collision_is_retried_and_fails_after_five_attempts(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll();
        $existing = $this->makeLink($poll);
        $existing->delete(); // код удалённой ссылки тоже занят

        $this->app->instance(ShortCodeGenerator::class, new class($existing->code) extends ShortCodeGenerator
        {
            public int $calls = 0;

            public function __construct(private string $taken) {}

            public function generate(): string
            {
                $this->calls++;

                return $this->calls < 4 ? $this->taken : 'abcdef012345';
            }
        });
        $this->post(route('admin.links.store', $poll), ['name' => 'С коллизиями'])->assertSessionHas('link_created');
        $this->assertDatabaseHas('short_links', ['code' => 'abcdef012345']);

        $this->app->instance(ShortCodeGenerator::class, new class($existing->code) extends ShortCodeGenerator
        {
            public function __construct(private string $taken) {}

            public function generate(): string
            {
                return $this->taken;
            }
        });
        $this->post(route('admin.links.store', $poll), ['name' => 'Всегда коллизия'])->assertSessionHas('error');
        $this->assertDatabaseMissing('short_links', ['name' => 'Всегда коллизия']);
    }

    public function test_list_shows_conversion_remaining_and_status(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll();
        $this->makeLink($poll, ['name' => 'Конверсия', 'max_responses' => 10, 'visits_count' => 8, 'responses_count' => 2]);
        $this->makeLink($poll, ['name' => 'Без переходов', 'is_active' => false]);
        $this->makeLink($poll, ['name' => 'Исчерпана', 'max_responses' => 1, 'responses_count' => 1, 'visits_count' => 3]);

        $this->get(route('admin.links.index', $poll))
            ->assertOk()
            ->assertSee('25,0 %')
            ->assertSee('33,3 %')
            ->assertSee('—')
            ->assertSee('неактивна')
            ->assertSee('лимит исчерпан')
            ->assertSee('активна');

        $link = ShortLink::where('name', 'Конверсия')->sole();
        $this->assertSame(8, $link->remaining());
    }

    public function test_link_can_be_deactivated_and_deleted_without_losing_responses(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll();
        $link = $this->makeLink($poll);
        $this->addResponse($poll, $link, [$poll->questions[0]->id => [$poll->questions[0]->options[0]->id]]);

        $this->post(route('admin.links.toggle', $link));
        $this->assertFalse($link->fresh()->is_active);
        $this->post(route('admin.links.toggle', $link));
        $this->assertTrue($link->fresh()->is_active);

        $this->delete(route('admin.links.destroy', $link))->assertSessionHas('success');

        $this->assertSoftDeleted($link);
        $this->assertDatabaseCount('responses', 1);
        $this->get(route('admin.responses.index', $poll))->assertSee('ссылка удалена')->assertSee($link->code);
    }
}
