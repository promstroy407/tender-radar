<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MaterialStore;
use App\Enums\MountingMethod;
use App\Jobs\RefreshMaterialPrices;
use App\Models\Material;
use App\Models\MaterialOffer;
use App\Models\User;
use App\Services\Design\Calculation\DesignCalculator;
use App\Services\Design\Calculation\MaterialLine;
use App\Services\Materials\MaterialPriceFetcher;
use App\Services\Materials\MaterialPriceRefresher;
use App\Services\Materials\MaterialPricing;
use App\Services\Materials\PagePriceExtractor;
use App\Services\Sleeper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsDesignHouse;
use Tests\TestCase;

/** Этап 3 раздела «Проект»: ведомость материалов и цены с сайтов магазинов. */
class MaterialsTest extends TestCase
{
    use BuildsDesignHouse;
    use RefreshDatabase;

    public function test_calculation_lists_materials_by_codes(): void
    {
        $calc = app(DesignCalculator::class)->calculate($this->houseWithLayout());

        // Те же группы, что в DesignCalculationTest: свет 8,6 м 3×1,5; розетки 10,1 + 10,4 м 3×2,5; ввод 12 м 3×6.
        $this->assertSame([
            'panel-12' => 1.0,
            'breaker-2p-c50' => 1.0,
            'breaker-1p-c10' => 1.0,
            'rcbo-1p-c16' => 2.0,
            'cable-3x1.5' => 9.0,
            'cable-3x2.5' => 21.0,
            'cable-3x6' => 12.0,
            'socket' => 2.0,
            'socket-ip44' => 1.0,
            'switch-1' => 1.0,
            'box-socket' => 4.0,
            // 29,1 м кабеля групп / 0,4 м = 72,75 → 73.
            'cable-clip' => 73.0,
        ], $this->materials($calc->materials));
        $this->assertSame('Кабель ВВГнг(А)-LS 3×2,5', $calc->materials[5]->name);
    }

    public function test_repair_needs_no_clips(): void
    {
        $calc = app(DesignCalculator::class)->calculate($this->houseWithLayout(['mounting' => MountingMethod::Repair]));

        $this->assertArrayNotHasKey('cable-clip', $this->materials($calc->materials));
    }

    public function test_price_per_unit_comes_from_pack_and_sum_is_rounded_once(): void
    {
        $offer = MaterialOffer::factory()->create(['pack_milli' => 3000, 'price_kopecks' => 1000, 'priced_at' => Carbon::now()]);
        $pricing = app(MaterialPricing::class);

        $price = $pricing->price($offer->material->load('offers'));

        $this->assertNotNull($price);
        // 10 ₽ за 3 шт.: 3,33 ₽ за штуку, а 2 шт. — 6,67 ₽ (не 3,33 × 2 = 6,66).
        $this->assertSame(333, $price->unitKopecks);
        $this->assertSame(667, $pricing->sum($price, 2000));
        $this->assertSame('Леман ПРО', $price->source);
        $this->assertFalse($price->stale);
    }

    public function test_first_store_with_price_wins_then_own_price(): void
    {
        $material = Material::factory()->create(['manual_price_kopecks' => 5000]);
        MaterialOffer::factory()->for($material)->create(['store' => MaterialStore::Lemana, 'price_kopecks' => null]);
        MaterialOffer::factory()->for($material)->create(['store' => MaterialStore::Vseinstrumenti, 'url' => 'https://www.vseinstrumenti.ru/product/1/', 'price_kopecks' => 1_257_000, 'pack_milli' => 100_000, 'priced_at' => Carbon::now()->subDays(20)]);
        $pricing = app(MaterialPricing::class);

        $price = $pricing->price($material->load('offers'));
        $this->assertNotNull($price);
        $this->assertSame('ВсеИнструменты', $price->source);
        $this->assertSame(12_570, $price->unitKopecks);
        $this->assertTrue($price->stale);

        $material->offers()->delete();
        $own = $pricing->price($material->load('offers'));
        $this->assertNotNull($own);
        $this->assertSame(5000, $own->unitKopecks);
        $this->assertSame('своя цена', $own->source);
    }

    public function test_price_is_read_from_page_markup(): void
    {
        $extractor = app(PagePriceExtractor::class);

        $jsonLd = '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Кабель","offers":{"@type":"Offer","price":"12580.00","priceCurrency":"RUB"}}</script>';
        $this->assertSame(1_258_000, $extractor->extract('<html>'.$jsonLd.'</html>'));
        $graph = '<script type="application/ld+json">{"@graph":[{"@type":"BreadcrumbList"},{"@type":"Product","offers":[{"@type":"Offer","price":329.9,"priceCurrency":"RUB"}]}]}</script>';
        $this->assertSame(32_990, $extractor->extract($graph));
        $this->assertSame(17_850, $extractor->extract('<meta itemprop="price" content="178.50">'));
        $this->assertSame(43_000, $extractor->extract('<meta property="product:price:amount" content="430">'));
        $this->assertNull($extractor->extract('<meta itemprop="price" content="0">'));
        $this->assertNull($extractor->extract('<script type="application/ld+json">{"@type":"Offer","price":"10","priceCurrency":"USD"}</script>'));
        $this->assertNull($extractor->extract('<p>Цена: 500 ₽</p>'));
    }

    public function test_fetcher_saves_price_and_keeps_old_one_on_error(): void
    {
        Http::fake([
            'lemanapro.ru/product/ok/' => Http::response('<meta itemprop="price" content="2550">'),
            'lemanapro.ru/product/blocked/' => Http::response('Доступ запрещён', 403),
            'lemanapro.ru/product/empty/' => Http::response('<html>Нет в наличии</html>'),
        ]);
        $ok = MaterialOffer::factory()->create(['url' => 'https://lemanapro.ru/product/ok/']);
        $blocked = MaterialOffer::factory()->create(['url' => 'https://lemanapro.ru/product/blocked/', 'price_kopecks' => 100_000, 'priced_at' => Carbon::parse('2026-11-30')]);
        $empty = MaterialOffer::factory()->create(['url' => 'https://lemanapro.ru/product/empty/']);
        $fetcher = app(MaterialPriceFetcher::class);

        $this->assertTrue($fetcher->refresh($ok));
        $this->assertFalse($fetcher->refresh($blocked));
        $this->assertFalse($fetcher->refresh($empty));

        $ok->refresh();
        $this->assertSame(255_000, $ok->price_kopecks);
        $this->assertNull($ok->error);
        $this->assertNotNull($ok->priced_at);
        $blocked->refresh();
        $this->assertSame(100_000, $blocked->price_kopecks);
        $this->assertSame('2026-11-30', $blocked->priced_at?->format('Y-m-d'));
        $this->assertStringContainsString('403', (string) $blocked->error);
        $this->assertNotNull($blocked->checked_at);
        $this->assertStringContainsString('цены на ней нет', (string) $empty->refresh()->error);
        Http::assertSent(fn ($request): bool => str_contains($request->header('User-Agent')[0] ?? '', 'TenderRadar'));
    }

    public function test_refresher_goes_through_all_links_with_pauses(): void
    {
        Http::fake(['*' => Http::response('<meta itemprop="price" content="100">')]);
        MaterialOffer::factory()->count(3)->create();
        $sleeper = new class extends Sleeper
        {
            public int $total = 0;

            public function sleep(int $seconds): void
            {
                $this->total += $seconds;
            }
        };
        $this->app->instance(Sleeper::class, $sleeper);

        $result = app(MaterialPriceRefresher::class)->run();

        $this->assertSame(['ok' => 3, 'failed' => 0], $result);
        $this->assertSame(6, $sleeper->total);
    }

    public function test_project_page_shows_materials_and_adds_them_to_catalog(): void
    {
        $admin = User::factory()->admin()->create();
        $project = $this->houseWithLayout();
        $cable = Material::factory()->create(['code' => 'cable-3x2.5', 'name' => 'Кабель ВВГнг(А)-LS 3×2,5', 'unit' => 'м']);
        MaterialOffer::factory()->for($cable)->create(['pack_milli' => 100_000, 'price_kopecks' => 1_742_600, 'priced_at' => Carbon::now()]);

        $this->actingAs($admin)->get('/design/'.$project->id)
            ->assertOk()
            ->assertSee('Материалы')
            ->assertSee('Подрозетник 68 мм')
            ->assertSee('нет цены — вписать ссылку на товар')
            // 174,26 ₽/м × 21 м = 3 659,46 ₽.
            ->assertSee("3\u{00A0}659,46")
            ->assertSee('без 11 поз. без цены');

        $this->assertSame(12, Material::query()->count());
        $this->assertSame('Подрозетник 68 мм', Material::query()->where('code', 'box-socket')->value('name'));
    }

    public function test_admin_sets_store_links_and_pack(): void
    {
        $admin = User::factory()->admin()->create();
        $material = Material::factory()->create(['unit' => 'м']);
        $old = MaterialOffer::factory()->for($material)->create(['url' => 'https://lemanapro.ru/product/old/', 'price_kopecks' => 500, 'priced_at' => Carbon::now()]);

        $this->actingAs($admin)->get('/materials')->assertOk()->assertSee($material->name);
        $this->actingAs($admin)->put('/materials/'.$material->id, [
            'name' => 'Кабель ВВГнг(А)-LS 3×1,5',
            'unit' => 'м',
            'manual_price_rubles' => '120,50',
            'offers' => [
                'lemana' => ['url' => 'https://lemanapro.ru/product/new/', 'pack' => '100'],
                'vseinstrumenti' => ['url' => 'https://www.vseinstrumenti.ru/product/kabel-1/', 'pack' => '0,5'],
                'etm' => ['url' => '', 'pack' => ''],
            ],
        ])->assertRedirect('/materials#material-'.$material->id);

        $material->refresh()->load('offers');
        $this->assertSame(12_050, $material->manual_price_kopecks);
        $lemana = $material->offers->firstWhere('store', MaterialStore::Lemana);
        $this->assertSame($old->id, $lemana?->id);
        $this->assertSame(100_000, $lemana->pack_milli);
        // Ссылка сменилась — старая цена к новому товару не относится.
        $this->assertNull($lemana->price_kopecks);
        $this->assertSame(500, $material->offers->firstWhere('store', MaterialStore::Vseinstrumenti)?->pack_milli);
        $this->assertCount(2, $material->offers);
    }

    public function test_links_only_to_the_store_site(): void
    {
        $admin = User::factory()->admin()->create();
        $material = Material::factory()->create();

        $this->actingAs($admin)->put('/materials/'.$material->id, [
            'name' => 'Кабель',
            'unit' => 'м',
            'offers' => [
                'lemana' => ['url' => 'https://evil.example/lemanapro.ru/', 'pack' => '1'],
                'vseinstrumenti' => ['url' => 'http://www.vseinstrumenti.ru/product/1/', 'pack' => '0'],
            ],
        ])->assertSessionHasErrors(['offers.lemana.url', 'offers.vseinstrumenti.url', 'offers.vseinstrumenti.pack']);

        $this->assertSame(0, MaterialOffer::query()->count());
    }

    public function test_refresh_button_queues_job_and_only_admins_see_materials(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $material = Material::factory()->create();

        $this->actingAs($admin)->post('/materials/refresh')->assertRedirect('/materials');
        Queue::assertPushed(RefreshMaterialPrices::class);

        $this->actingAs($user)->get('/materials')->assertForbidden();
        $this->actingAs($user)->post('/materials/refresh')->assertForbidden();
        $this->actingAs($user)->put('/materials/'.$material->id, ['name' => 'x', 'unit' => 'м'])->assertForbidden();
    }

    /**
     * @param  list<MaterialLine>  $lines
     * @return array<string, float>
     */
    private function materials(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $out[$line->code] = $line->quantity();
        }

        return $out;
    }
}
