<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\OwnerMessage;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelegramLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_gets_one_time_link_and_signs_in_without_password(): void
    {
        $admin = User::factory()->admin()->create();
        $this->app->make(SettingsService::class)->put(SettingKey::TelegramOwnerChatId, '123456');

        $this->get('/login')->assertOk()->assertSee('Войти через Telegram');
        $this->post('/login/telegram')->assertRedirect('/login')->assertSessionHas('status');

        $text = (string) OwnerMessage::query()->sole()->text;
        $this->assertSame(1, preg_match('#/login/telegram/([A-Za-z0-9]{48})#', $text, $m));
        $token = $m[1] ?? '';

        // Превью Telegram открывает ссылку — вход не тратится.
        $this->get('/login/telegram/'.$token)->assertOk()->assertSee('Войти');
        $this->get('/login/telegram/'.$token)->assertOk();
        $this->assertGuest();

        $this->post('/login/telegram/'.$token)->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);

        // Второй раз ссылка не работает.
        $this->post('/logout');
        $this->post('/login/telegram/'.$token)->assertRedirect('/login')->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_button_is_limited_and_needs_linked_owner_chat(): void
    {
        User::factory()->admin()->create();

        $this->post('/login/telegram')->assertSessionHas('error');
        $this->assertSame(0, OwnerMessage::query()->count());

        $this->app->make(SettingsService::class)->put(SettingKey::TelegramOwnerChatId, '123456');
        $this->post('/login/telegram')->assertSessionHas('status');
        $this->post('/login/telegram')->assertSessionHas('status');
        $this->assertSame(1, OwnerMessage::query()->count());
    }

    public function test_wrong_token_does_not_sign_in(): void
    {
        User::factory()->admin()->create();

        $this->post('/login/telegram/'.str_repeat('a', 48))->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_link_works_when_cache_returns_id_as_string(): void
    {
        // Так отдаёт Redis на сервере: «Ссылка устарела» у владельца 19.12.2026.
        $admin = User::factory()->admin()->create();
        $token = str_repeat('b', 48);
        $this->app->make('cache')->store()->put('telegram-login:'.hash('sha256', $token), (string) $admin->id, 600);

        $this->post('/login/telegram/'.$token)->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);
    }
}
