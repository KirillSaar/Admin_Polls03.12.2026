<?php

namespace Tests\Feature;

use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_guest_is_redirected_to_login_form(): void
    {
        $this->get('/admin/polls')->assertRedirect('/admin/login');
        $this->get('/admin/categories')->assertRedirect('/admin/login');
        $this->get('/admin/audit')->assertRedirect('/admin/login');
        $this->post('/admin/categories', ['title' => 'Новая категория'])->assertRedirect('/admin/login');

        $this->assertDatabaseCount('categories', 0);
        $this->get('/admin/login')->assertOk()->assertSee('Вход в админ-панель');
    }

    public function test_admin_logs_in_and_session_id_is_regenerated(): void
    {
        $this->admin();
        $this->get('/admin/login');
        $before = session()->getId();

        $this->post('/admin/login', ['login' => 'admin', 'password' => 'toor'])
            ->assertRedirect(route('admin.polls.index'));

        $this->assertAuthenticatedAs($this->admin());
        $this->assertNotSame($before, session()->getId());
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->admin();

        $this->post('/admin/login', ['login' => 'admin', 'password' => 'wrong'])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_login_is_blocked_for_60_seconds_after_five_failed_attempts(): void
    {
        $this->admin();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['login' => 'admin', 'password' => 'wrong'])->assertSessionHasErrors('login');
        }

        // Даже верный пароль не принимается во время блокировки
        $this->post('/admin/login', ['login' => 'admin', 'password' => 'toor'])
            ->assertSessionHasErrors('login')
            ->assertSessionHas('lockout_seconds', fn ($s) => $s > 0 && $s <= 60);
        $this->assertGuest();

        // Блокировка — для пары «логин + IP»: с другого IP вход возможен
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->post('/admin/login', ['login' => 'admin', 'password' => 'toor']);
        $this->assertAuthenticated();
    }

    public function test_block_expires_after_60_seconds(): void
    {
        $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['login' => 'admin', 'password' => 'wrong']);
        }

        $this->travel(61)->seconds();

        $this->post('/admin/login', ['login' => 'admin', 'password' => 'toor'])
            ->assertRedirect(route('admin.polls.index'));
        $this->assertAuthenticated();
    }

    public function test_successful_login_resets_failed_attempts_counter(): void
    {
        $this->admin();

        for ($i = 0; $i < 4; $i++) {
            $this->post('/admin/login', ['login' => 'admin', 'password' => 'wrong']);
        }
        $this->post('/admin/login', ['login' => 'admin', 'password' => 'toor']);
        $this->assertAuthenticated();
        $this->post('/admin/logout');
        $this->assertGuest();

        // Без сброса это были бы попытки 6–9 и вход был бы заблокирован
        for ($i = 0; $i < 4; $i++) {
            $this->post('/admin/login', ['login' => 'admin', 'password' => 'wrong']);
        }
        $this->post('/admin/login', ['login' => 'admin', 'password' => 'toor'])
            ->assertRedirect(route('admin.polls.index'));
        $this->assertAuthenticated();
    }

    public function test_logout_works_only_by_post_and_invalidates_session(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin/logout')->assertStatus(405);
        $this->assertAuthenticated();

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->get('/admin/polls')->assertRedirect('/admin/login');
    }

    public function test_passwords_are_stored_hashed(): void
    {
        $admin = $this->admin();

        $this->assertNotSame('toor', $admin->getRawOriginal('password'));
        $this->assertTrue(password_verify('toor', $admin->getRawOriginal('password')));
    }
}
