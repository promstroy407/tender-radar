<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\OwnerMessage;
use App\Services\OwnerMessages\OwnerInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerInboxTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');
        $this->dir = sys_get_temp_dir().'/owner-inbox-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/files', 0777, true);
        $this->app->when(OwnerInbox::class)->needs('$dir')->give($this->dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));

        parent::tearDown();
    }

    public function test_imports_text_reminder_once(): void
    {
        $this->put('20261204-1040-a', ['text' => 'Позвонить поставщику', 'send_at' => now()->addDay()->toIso8601String()]);

        $this->command('owner-messages:import')->expectsOutput('Принято: 1')->assertSuccessful();
        $this->command('owner-messages:import')->doesntExpectOutputToContain('Принято')->assertSuccessful();

        $message = OwnerMessage::query()->sole();
        $this->assertSame('Позвонить поставщику', $message->text);
        $this->assertSame('20261204-1040-a', $message->external_id);
        $this->assertNull($message->sent_at);
    }

    public function test_imports_attachment_into_own_storage(): void
    {
        file_put_contents($this->dir.'/files/proekt.pdf', '%PDF-1.4 test');
        $this->put('p1', ['text' => 'Проект', 'file' => 'files/proekt.pdf', 'file_name' => 'Проект_ЭОМ.pdf']);

        $this->command('owner-messages:import')->assertSuccessful();

        $message = OwnerMessage::query()->sole();
        $this->assertSame('Проект_ЭОМ.pdf', $message->file_name);
        $this->assertNotNull($message->file_path);
        Storage::disk('local')->assertExists((string) $message->file_path);
    }

    public function test_rejects_bad_files_without_retrying(): void
    {
        file_put_contents($this->dir.'/broken.json', '{не json');
        $this->put('escape', ['text' => 'x', 'file' => 'files/../../etc/passwd']);
        $this->put('late', ['text' => 'x', 'send_at' => now()->subDay()->toIso8601String()]);
        $this->put('empty', ['text' => '']);

        $this->command('owner-messages:import')->assertSuccessful();
        $this->command('owner-messages:import')->assertSuccessful();

        $this->assertSame(4, OwnerMessage::query()->count());
        $this->assertSame(0, OwnerMessage::query()->pending()->count());
        $this->assertStringContainsString('не JSON', (string) OwnerMessage::query()->where('external_id', 'broken')->value('last_error'));
        $this->assertStringContainsString('не найдено', (string) OwnerMessage::query()->where('external_id', 'escape')->value('last_error'));
    }

    public function test_cancel_and_old_files(): void
    {
        $this->put('r1', ['text' => 'Напомнить', 'send_at' => now()->addHour()->toIso8601String()]);
        $this->command('owner-messages:import')->assertSuccessful();

        $this->put('c1', ['cancel' => 'r1']);
        $this->put('old', ['text' => 'Старое'], Carbon::now()->subDays(3)->getTimestamp());
        $this->command('owner-messages:import')->assertSuccessful();

        $this->assertFalse(OwnerMessage::query()->where('external_id', 'r1')->exists());
        $this->assertFalse(OwnerMessage::query()->where('external_id', 'old')->exists());
    }

    public function test_missing_inbox_is_fine(): void
    {
        $this->app->when(OwnerInbox::class)->needs('$dir')->give($this->dir.'/nope');

        $this->command('owner-messages:import')->assertSuccessful();
        $this->assertSame(0, OwnerMessage::query()->count());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function put(string $id, array $data, ?int $mtime = null): void
    {
        $path = $this->dir.'/'.$id.'.json';
        file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        touch($path, $mtime ?? time());
    }
}
