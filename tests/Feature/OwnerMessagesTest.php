<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Jobs\SendOwnerMessage;
use App\Models\OwnerMessage;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class OwnerMessagesTest extends TestCase
{
    use RefreshDatabase;

    private const BOT_TOKEN = '123456:SECRET-bot-token';

    private const PROXY = 'https://tg.example.test/very-secret-path-123';

    private const TOKEN = 'owner-messages-token-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.owner_messages.token' => self::TOKEN,
            'services.telegram' => [
                'bot_token' => self::BOT_TOKEN,
                'api_url' => self::PROXY,
                'webhook_secret' => 'hook-secret',
                'updates_mode' => 'webhook',
            ],
        ]);
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->app->make(SettingsService::class)->put(SettingKey::TelegramOwnerChatId, '777');
    }

    public function test_requires_token(): void
    {
        $this->postJson('/api/owner-messages', ['text' => 'Привет'])->assertUnauthorized();
        $this->withToken('wrong')->postJson('/api/owner-messages', ['text' => 'Привет'])->assertUnauthorized();
        $this->getJson('/api/owner-messages')->assertUnauthorized();

        config(['services.owner_messages.token' => '']);
        $this->withToken('')->postJson('/api/owner-messages', ['text' => 'Привет'])->assertUnauthorized();

        $this->assertDatabaseCount('owner_messages', 0);
    }

    public function test_message_now_is_sent_through_proxy_right_away(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);

        $this->post_(['text' => 'Проект готов, смотрите почту'])->assertCreated();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r): bool => $r->url() === self::PROXY.'/bot'.self::BOT_TOKEN.'/sendMessage'
            && $r['chat_id'] === 777 && $r['text'] === 'Проект готов, смотрите почту');
        $this->assertNotNull(OwnerMessage::query()->sole()->sent_at);
    }

    public function test_reminder_waits_for_its_time_then_command_sends_it_once(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->post_(['text' => 'Позвонить в Яндекс Бизнес', 'send_at' => '2026-12-05T09:30:00+03:00'])
            ->assertCreated()
            ->assertJsonPath('send_at', '2026-12-05T09:30:00+03:00');
        Queue::assertNotPushed(SendOwnerMessage::class);

        $this->command('owner-messages:send')->assertSuccessful();
        Http::assertNothingSent();

        Carbon::setTestNow('2026-12-05 09:30:30');
        $this->command('owner-messages:send')->expectsOutput('Отправлено: 1')->assertSuccessful();
        $this->command('owner-messages:send')->assertSuccessful();

        Http::assertSentCount(1);
        Carbon::setTestNow();
    }

    public function test_file_with_caption_is_uploaded_and_removed_after_sending(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);

        $this->post_([
            'text' => 'Проект ЭОМ дома',
            'file' => UploadedFile::fake()->create('p.pdf', 300, 'application/pdf'),
            'file_name' => 'Проект_ЭОМ_дом.pdf',
        ])->assertCreated()->assertJsonPath('file_name', 'Проект_ЭОМ_дом.pdf');

        Http::assertSent(function (Request $r): bool {
            $parts = collect($r->data())->keyBy('name');

            return str_ends_with($r->url(), '/sendDocument')
                && $r->isMultipart()
                && $parts['chat_id']['contents'] === '777'
                && $parts['caption']['contents'] === 'Проект ЭОМ дома'
                && $parts['document']['filename'] === 'Проект_ЭОМ_дом.pdf';
        });
        $this->assertSame([], Storage::disk('local')->allFiles('owner-messages'));
        $this->assertNull(OwnerMessage::query()->sole()->file_path);
    }

    public function test_long_text_goes_before_file_and_is_split(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);

        $this->post_([
            'text' => str_repeat('а', 4000),
            'file' => UploadedFile::fake()->create('a.xlsx', 10),
        ])->assertCreated();

        Http::assertSentCount(2);
        Http::assertSentInOrder([
            fn (Request $r): bool => str_ends_with($r->url(), '/sendMessage') && mb_strlen((string) $r['text']) === 4000,
            fn (Request $r): bool => str_ends_with($r->url(), '/sendDocument')
                && ! collect($r->data())->contains('name', 'caption'),
        ]);
    }

    public function test_failure_is_retried_three_times_then_stops_without_leaking_secrets(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => false, 'description' => 'Bad Gateway'], 502)]);
        $message = OwnerMessage::factory()->due()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->command('owner-messages:send')->assertSuccessful();
        }

        Http::assertSentCount(OwnerMessage::MAX_ATTEMPTS);
        $message->refresh();
        $this->assertNull($message->sent_at);
        $this->assertSame(OwnerMessage::MAX_ATTEMPTS, $message->attempts);
        $this->assertStringContainsString('Bad Gateway', (string) $message->last_error);
        $this->assertStringNotContainsString(self::BOT_TOKEN, (string) $message->last_error);
        $this->assertStringNotContainsString('very-secret-path', (string) $message->last_error);
    }

    public function test_unlinked_chat_keeps_message_with_explanation(): void
    {
        Queue::fake();
        Http::fake();
        $this->app->make(SettingsService::class)->forget(SettingKey::TelegramOwnerChatId);
        $message = OwnerMessage::factory()->due()->create();

        $this->command('owner-messages:send')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertStringContainsString('не привязан', (string) $message->refresh()->last_error);
    }

    public function test_list_and_cancel_pending(): void
    {
        Queue::fake();
        $later = OwnerMessage::factory()->create(['text' => 'Позже', 'send_at' => now()->addDays(2)]);
        $sooner = OwnerMessage::factory()->create(['text' => 'Раньше', 'send_at' => now()->addHour()]);
        $sent = OwnerMessage::factory()->create(['sent_at' => now()->subHour()]);

        $this->withToken(self::TOKEN)->getJson('/api/owner-messages')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $sooner->id)
            ->assertJsonPath('data.1.id', $later->id);

        $this->withToken(self::TOKEN)->deleteJson('/api/owner-messages/'.$later->id)->assertNoContent();
        $this->withToken(self::TOKEN)->deleteJson('/api/owner-messages/'.$sent->id)->assertConflict();
        $this->assertModelMissing($later);
        $this->assertModelExists($sent);
    }

    public function test_validation(): void
    {
        Queue::fake();

        $this->post_([])->assertUnprocessable()->assertJsonValidationErrors(['text']);
        $this->post_(['text' => str_repeat('я', 4001)])->assertUnprocessable()->assertJsonValidationErrors(['text']);
        $this->post_(['text' => 'x', 'send_at' => 'завтра'])->assertUnprocessable()->assertJsonValidationErrors(['send_at']);
        $this->post_(['text' => 'x', 'send_at' => now()->subHour()->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors(['send_at']);
        $this->post_(['text' => 'x', 'send_at' => now()->addYears(3)->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors(['send_at']);
        $this->post_(['file' => UploadedFile::fake()->create('big.zip', 46081)])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->post_(['text' => 'x', 'file_name' => '../etc/passwd'])
            ->assertUnprocessable()->assertJsonValidationErrors(['file_name']);
        $this->post_(['text' => 'x', 'file_name' => str_repeat('ф', 256)])
            ->assertUnprocessable()->assertJsonValidationErrors(['file_name']);

        $this->assertDatabaseCount('owner_messages', 0);
    }

    public function test_token_command_writes_env(): void
    {
        $dir = sys_get_temp_dir().'/owner-token-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/.env', "APP_NAME=Test\n");
        $this->app->useEnvironmentPath($dir);
        $this->app->make(SettingsService::class)->forget(SettingKey::TelegramOwnerChatId);

        $this->command('owner-messages:token')->expectsOutputToContain('показывается здесь')->assertSuccessful();

        $this->assertMatchesRegularExpression('/^OWNER_MESSAGES_TOKEN=[0-9a-f]{64}$/m', (string) file_get_contents($dir.'/.env'));
        @unlink($dir.'/.env');
        @rmdir($dir);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function post_(array $data): TestResponse
    {
        return $this->withToken(self::TOKEN)->post('/api/owner-messages', $data, ['Accept' => 'application/json']);
    }
}
