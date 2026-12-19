<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OfferChannel;
use App\Enums\SettingKey;
use App\Mail\KpMail;
use App\Models\Contract;
use App\Models\Estimate;
use App\Models\EstimateFile;
use App\Models\EstimateLine;
use App\Models\Offer;
use App\Models\OwnerMessage;
use App\Models\PriceItem;
use App\Models\Region;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AutoSendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 09:37:00');
        config(['mail.default' => 'log']);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_mail_settings_store_password_secretly(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put('/settings/mail', ['address' => 'Elektrostroymariyel@yandex.ru', 'password' => 'abcd efgh ijkl mnop'])
            ->assertRedirect('/settings/mail');

        $settings = $this->app->make(SettingsService::class);
        $this->assertSame('elektrostroymariyel@yandex.ru', $settings->get(SettingKey::MailAddress));
        $this->assertSame('abcdefghijklmnop', $settings->get(SettingKey::MailPassword));
        $this->actingAs($admin)->get('/settings/mail')->assertOk()->assertSee('подключён')->assertDontSee('abcdefghijklmnop');

        // Пустой пароль — прежний остаётся.
        $this->actingAs($admin)->put('/settings/mail', ['address' => 'elektrostroymariyel@yandex.ru', 'password' => '']);
        $this->assertSame('abcdefghijklmnop', $settings->get(SettingKey::MailPassword));

        $this->actingAs($admin)->put('/settings/mail', ['address' => 'someone@gmail.com'])->assertSessionHasErrors('address');
        $this->actingAs(User::factory()->create())->get('/settings/mail')->assertForbidden();
        $this->actingAs(User::factory()->create())->put('/settings/mail', ['address' => 'x@yandex.ru'])->assertForbidden();
    }

    public function test_test_letter_goes_to_own_mailbox(): void
    {
        $this->connectMail();

        $this->actingAs(User::factory()->admin()->create())->post('/settings/mail/test')
            ->assertSessionHas('status');

        $this->assertSame('elektrostroymariyel@yandex.ru', config('mail.from.address'));
        $this->assertSame('smtp.yandex.ru', config('mail.mailers.kp.host'));
    }

    public function test_disabled_auto_send_sends_nothing(): void
    {
        $this->connectMail();
        $this->candidate();

        $this->command('offers:auto-send')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, Offer::query()->count());
    }

    public function test_enabled_auto_send_mails_candidates_and_reports_to_owner(): void
    {
        $this->connectMail();
        $admin = User::factory()->admin()->create();
        $contract = $this->candidate();

        $this->actingAs($admin)->post('/auto-offers/enabled')->assertSessionHas('status');
        $this->command('offers:auto-send')->assertSuccessful();

        Mail::assertSent(KpMail::class, fn (KpMail $mail): bool => $mail->hasTo((string) $contract->company->email));
        $offer = Offer::query()->sole();
        $this->assertSame(OfferChannel::Email, $offer->channel);
        $this->assertSame($admin->id, $offer->user_id);
        $this->assertStringContainsString('Письма победителям сегодня: 1.', (string) OwnerMessage::query()->sole()->text);

        // Второй запуск в тот же день — этому победителю уже писали.
        $this->command('offers:auto-send')->assertSuccessful();
        Mail::assertSentCount(1);

        $this->actingAs($admin)->delete('/auto-offers/enabled');
        $this->assertSame('0', $this->app->make(SettingsService::class)->get(SettingKey::AutoSendEnabled));
    }

    public function test_auto_send_cannot_be_enabled_without_mail_or_by_non_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())->post('/auto-offers/enabled')->assertSessionHas('error');
        $this->assertNull($this->app->make(SettingsService::class)->get(SettingKey::AutoSendEnabled));

        $this->actingAs(User::factory()->create())->post('/auto-offers/enabled')->assertForbidden();
    }

    private function connectMail(): void
    {
        $settings = $this->app->make(SettingsService::class);
        $settings->put(SettingKey::MailAddress, 'elektrostroymariyel@yandex.ru');
        $settings->put(SettingKey::MailPassword, 'abcdefghijklmnop');
    }

    /** Контракт, который проходит строгий отбор: 5 наших работ по 120 шт × 760 ₽ = 456 000 ₽. */
    private function candidate(): Contract
    {
        $region = Region::factory()->create(['is_enabled' => true, 'min_amount_kopecks' => 0]);
        $contract = Contract::factory()->hot()->create(['region_code' => $region->code, 'signed_at' => '2026-12-18']);
        $estimate = Estimate::factory()->create(['contract_id' => $contract->id]);
        $file = EstimateFile::factory()->create(['estimate_id' => $estimate->id]);
        $item = PriceItem::factory()->create(['unit' => 'шт', 'gesn_code' => null, 'work_price_kopecks' => 76_000, 'work_price_is_market' => false]);
        for ($i = 1; $i <= 5; $i++) {
            EstimateLine::factory()->create([
                'estimate_file_id' => $file->id, 'estimate_id' => $estimate->id, 'position' => $i,
                'name' => 'Извещатель пожарный дымовой, строка '.$i, 'unit' => 'шт', 'quantity_milli' => 120_000, 'price_item_id' => $item->id,
            ]);
        }

        return $contract;
    }
}
