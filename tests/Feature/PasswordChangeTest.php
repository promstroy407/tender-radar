<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_user_sets_new_password(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get('/settings')->assertOk()->assertSee($user->email)->assertSee('Сменить пароль');

        $this->actingAs($user)->put('/password', ['password' => 'новый-пароль-123', 'password_confirmation' => 'новый-пароль-123'])
            ->assertRedirect('/settings')
            ->assertSessionHas('status');
        $this->assertTrue(Hash::check('новый-пароль-123', (string) $user->refresh()->password));
    }

    public function test_short_or_mismatched_password_is_rejected(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->put('/password', ['password' => 'короткий', 'password_confirmation' => 'короткий'])->assertSessionHasErrors('password');
        $this->actingAs($user)->put('/password', ['password' => 'новый-пароль-123', 'password_confirmation' => 'другой-пароль-123'])->assertSessionHasErrors('password');
    }

    public function test_guest_cannot_change_password(): void
    {
        $this->put('/password', ['password' => 'новый-пароль-123', 'password_confirmation' => 'новый-пароль-123'])->assertRedirect('/login');
    }
}
