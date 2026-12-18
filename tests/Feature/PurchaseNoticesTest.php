<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ContractKind;
use App\Enums\EisSource;
use App\Enums\ProcurementLaw;
use App\Enums\SettingKey;
use App\Jobs\ImportEisDay;
use App\Models\Contract;
use App\Models\Deal;
use App\Models\PurchaseNotice;
use App\Models\Region;
use App\Models\User;
use App\Services\Eis\EisImporter;
use App\Services\Eis\EisImportLog;
use App\Services\Eis\NoticeImporter;
use App\Services\SettingsService;
use App\Services\Sleeper;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesEis;
use Tests\TestCase;
use Tests\Unit\Notice223XmlParserTest;
use Tests\Unit\NoticeXmlParserTest;

class PurchaseNoticesTest extends TestCase
{
    use FakesEis;
    use RefreshDatabase;

    private const URL = 'https://int.example.test/eis-integration/services/getDocsIP';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.eis' => ['token' => null, 'url_44' => self::URL]]);
        $this->app->instance(Sleeper::class, new class extends Sleeper
        {
            public function sleep(int $seconds): void {}
        });
        Http::preventStrayRequests();
        Region::factory()->create(['code' => '59', 'name' => 'Пермский край', 'is_enabled' => false]);
        $this->app->make(SettingsService::class)->put(SettingKey::EisToken, 'eis-token-1234567890-abcdef');
        Carbon::setTestNow('2026-11-30 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_humidification_notices_of_every_type_are_collected_in_any_region(): void
    {
        $this->fakeEis([
            'notice_1.xml' => $this->notice('0156300000126000001', 'Поставка и монтаж системы увлажнения воздуха для детской поликлиники'),
            'notice_2.xml' => $this->notice('0156300000126000002', 'Поставка фанеры для мастерской', 'Фанера березовая'),
            'notice_3.xml' => $this->notice('0156300000126000003', 'Поставка увлажнителей кислорода медицинских'),
            'readme.txt' => 'не XML',
        ]);

        $this->runDay(EisSource::Notices);

        // Один и тот же архив пришёл на все четыре способа закупки — дублей нет.
        $notice = PurchaseNotice::query()->sole();
        $this->assertSame('0156300000126000001', $notice->purchase_number);
        $this->assertSame(ProcurementLaw::Fz44, $notice->law);
        $this->assertSame('59', $notice->region_code);
        $this->assertSame(48_000_050, $notice->max_price_kopecks);
        $this->assertSame('2026-12-07 07:00', $notice->submission_ends_at?->utc()->format('Y-m-d H:i'));
        $this->assertSame('zakupki@example.test', $notice->contact_email);

        foreach (NoticeImporter::DOCUMENT_TYPES as $type) {
            Http::assertSent(fn (Request $request): bool => str_contains($request->body(), '<orgRegion>59</orgRegion><subsystemType>PRIZ</subsystemType><documentType44>'.$type.'</documentType44>'));
        }

        $log = $this->app->make(EisImportLog::class)->entries();
        // 4 способа 44-ФЗ и 5 — 223-ФЗ; извещение 44-ФЗ разбирается только разбором 44-ФЗ.
        $this->assertSame(['region' => '59', 'source' => 'notices', 'archives' => 9, 'matched' => 4, 'saved' => 4], array_intersect_key($log[0], array_flip(['region', 'source', 'archives', 'matched', 'saved'])));
    }

    public function test_223_notices_are_collected_too(): void
    {
        $this->fakeEis(['notice_223.xml' => Notice223XmlParserTest::xml()]);

        $this->runDay(EisSource::Notices);

        $notice = PurchaseNotice::query()->sole();
        $this->assertSame(ProcurementLaw::Fz223, $notice->law);
        $this->assertSame('32699999001', $notice->purchase_number);
        $this->assertSame('59', $notice->region_code);
        $this->assertSame(25_741_250, $notice->max_price_kopecks);
        $this->assertSame('2026-12-24 05:00', $notice->submission_ends_at?->utc()->format('Y-m-d H:i'));

        foreach (NoticeImporter::DOCUMENT_TYPES_223 as $type) {
            Http::assertSent(fn (Request $request): bool => str_contains($request->body(), '<orgRegion>59</orgRegion><subsystemType>RI223</subsystemType><documentType223>'.$type.'</documentType223>'));
        }

        $this->actingAs(User::factory()->admin()->create())->get('/purchases')
            ->assertOk()
            ->assertSee('223-ФЗ')
            ->assertSee('Монтаж системы увлажнения воздуха в здании музея');
    }

    public function test_older_version_does_not_overwrite_newer_one(): void
    {
        PurchaseNotice::factory()->create([
            'purchase_number' => '0156300000126000001', 'region_code' => '59', 'version_number' => 3, 'subject' => 'Редакция 3',
        ]);
        $this->fakeEis(['notice_1.xml' => $this->notice('0156300000126000001', 'Поставка пароувлажнителей')]);

        $this->runDay(EisSource::Notices);

        $this->assertSame('Редакция 3', PurchaseNotice::query()->sole()->subject);
    }

    public function test_purchases_page_lists_open_and_recently_closed_notices(): void
    {
        $region = Region::query()->findOrFail('59');
        PurchaseNotice::factory()->create(['region_code' => $region->code, 'subject' => 'Поставка форсуночной системы увлажнения в школу', 'submission_ends_at' => '2026-12-05 10:00:00']);
        PurchaseNotice::factory()->create(['region_code' => $region->code, 'subject' => 'Техническое обслуживание пароувлажнителей', 'submission_ends_at' => '2026-12-02 10:00:00']);
        $closed = PurchaseNotice::factory()->create(['region_code' => $region->code, 'subject' => 'Монтаж системы увлажнения воздуха', 'submission_ends_at' => '2026-11-25 10:00:00']);
        $contract = Contract::factory()->create(['region_code' => $region->code, 'notification_number' => $closed->purchase_number]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/purchases')
            ->assertOk()
            // Ближайший срок подачи — сверху.
            ->assertSeeInOrder(['Техническое обслуживание пароувлажнителей', 'Поставка форсуночной системы увлажнения в школу'])
            ->assertSee('Идёт приём заявок <span class="n">2</span>', false)
            ->assertSee('УВЛАЖНЕНИЕ · ОБСЛУЖИВАНИЕ')
            ->assertSee('https://zakupki.gov.ru/epz/order/extendedsearch/results.html?searchString=', false)
            ->assertDontSee('Монтаж системы увлажнения воздуха');

        $this->actingAs($admin)->get('/purchases?status=closed')
            ->assertOk()
            ->assertSee('Монтаж системы увлажнения воздуха')
            ->assertSee('Контракт заключён, победитель')
            ->assertSee(route('tenders.show', $contract), false);

        $this->actingAs($admin)->get('/purchases?hum=supply&region=59')
            ->assertOk()
            ->assertSee('Поставка форсуночной системы увлажнения в школу')
            ->assertDontSee('Техническое обслуживание пароувлажнителей');

        $this->actingAs($admin)->get('/purchases?status=old')->assertSessionHasErrors('status');
        $this->actingAs(User::factory()->create())->get('/purchases')->assertForbidden();

        // Из ленты победителей по увлажнению — переключатель на закупки со счётчиком открытых.
        $this->actingAs($admin)->get('/?filter=humidification')
            ->assertOk()
            ->assertSee('Закупки <span class="n">2</span>', false);
    }

    public function test_notices_closed_over_30_days_ago_are_pruned_daily(): void
    {
        PurchaseNotice::factory()->create(['region_code' => '59', 'purchase_number' => 'A1', 'submission_ends_at' => '2026-10-30 10:00:00']);
        PurchaseNotice::factory()->create(['region_code' => '59', 'purchase_number' => 'A2', 'submission_ends_at' => '2026-11-05 10:00:00']);
        PurchaseNotice::factory()->create(['region_code' => '59', 'purchase_number' => 'A3', 'submission_ends_at' => null, 'published_at' => '2026-10-01 10:00:00']);

        $this->command('notices:prune-stale')->expectsOutputToContain('Удалено устаревших закупок: 2')->assertSuccessful();

        $this->assertSame(['A2'], PurchaseNotice::query()->pluck('purchase_number')->all());

        $events = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, 'notices:prune-stale'),
        ));
        $this->assertCount(1, $events);
        $this->assertSame('27 5 * * *', $events[0]->expression);
    }

    public function test_first_collection_junk_is_removed_once(): void
    {
        $keep = PurchaseNotice::factory()->create(['region_code' => '59', 'subject' => 'Монтаж системы увлажнения воздуха в музее']);
        PurchaseNotice::factory()->create(['region_code' => '59', 'subject' => 'Поставка медицинских изделий (Камера увлажнения воздуха для линии вдоха)']);
        $gift = Contract::factory()->create(['region_code' => '59', 'kind' => ContractKind::Humidification, 'subject' => 'Поставка подарочной продукции']);
        $inWork = Contract::factory()->create(['region_code' => '59', 'kind' => ContractKind::Humidification, 'subject' => 'Поставка товаров']);
        Deal::factory()->tender()->create(['contract_id' => $inWork->id]);

        $migration = require database_path('migrations/2026_12_01_000001_recheck_humidification.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();

        $this->assertSame([$keep->id], PurchaseNotice::query()->pluck('id')->all());
        $this->assertNull(Contract::query()->find($gift->id));
        // Со сделкой — остаётся, даже если не по профилю.
        $this->assertNotNull(Contract::query()->find($inWork->id));
    }

    private function runDay(EisSource $source): void
    {
        (new ImportEisDay('59', '2026-11-27', $source))->handle(
            $this->app->make(EisImporter::class),
            $this->app->make(NoticeImporter::class),
            $this->app->make(EisImportLog::class),
        );
    }

    private function notice(string $number, string $subject, string $objectName = 'Увлажнитель воздуха ультразвуковой'): string
    {
        return strtr(NoticeXmlParserTest::xml(), [
            '0373200999926000001' => $number,
            'Поставка увлажнителей воздуха для детской поликлиники' => $subject,
            'Увлажнитель воздуха ультразвуковой' => $objectName,
        ]);
    }
}
