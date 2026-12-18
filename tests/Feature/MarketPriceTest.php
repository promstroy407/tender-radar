<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LineMatch;
use App\Enums\PriceSection;
use App\Models\EstimateLine;
use App\Models\OwnerMessage;
use App\Models\PriceItem;
use App\Models\User;
use App\Services\Estimates\PriceResolver;
use App\Services\Normatives\NormativePrice;
use App\Services\Normatives\NormativePricer;
use Database\Seeders\MarketPriceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketPriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_market_price_is_maximum_of_sources_and_used_only_without_own_price(): void
    {
        $item = PriceItem::factory()->create([
            'unit' => 'м',
            'work_price_kopecks' => null,
            'gesn_code' => null,
            'market_sources' => [
                ['title' => 'Прайс 1', 'url' => 'https://a.example.test', 'price_kopecks' => 100_000],
                ['title' => 'Прайс 2', 'url' => 'https://b.example.test', 'price_kopecks' => 150_000],
                ['title' => 'Прайс 3', 'url' => 'https://c.example.test', 'price_kopecks' => 120_001],
            ],
        ]);
        $resolver = $this->app->make(PriceResolver::class);

        // Берётся максимальная из источников: 1 500 ₽.
        $this->assertSame(150_000, $item->marketPriceKopecks());
        $this->assertSame(150_000, $resolver->unitPrice($item, '12'));
        $this->assertTrue($resolver->isMarket($item, '12'));

        $item->update(['work_price_kopecks' => 90_000]);
        $this->assertSame(90_000, $resolver->unitPrice($item->fresh() ?? $item, '12'));
        $this->assertFalse($resolver->isMarket($item->fresh() ?? $item, '12'));
    }

    public function test_norm_wins_over_market_and_manual_price_wins(): void
    {
        // Норма региона — 2 934,39 ₽/шт (как у дымового извещателя в Подмосковье).
        $this->app->instance(NormativePricer::class, new class extends NormativePricer
        {
            public function __construct() {}

            public function price(PriceItem $item, string $region): ?NormativePrice
            {
                return $item->gesn_code === null ? null : new NormativePrice(293_439, (string) $item->gesn_code, '2026-4', 97, 51);
            }
        });
        $resolver = $this->app->make(PriceResolver::class);
        $item = PriceItem::factory()->create([
            'gesn_code' => '10-08-002-02', 'work_price_kopecks' => 76_000, 'work_price_is_market' => true,
            'market_sources' => [['title' => 'Прайс', 'url' => 'https://a.example.test', 'price_kopecks' => 76_000]],
        ]);

        // Рынок 760 ₽ ниже нормы — считается по норме.
        $this->assertSame(293_439, $resolver->unitPrice($item, '50'));
        $this->assertFalse($resolver->isMarket($item, '50'));

        // Рынок выше нормы — всё равно по норме (решение владельца 18.12.2026).
        $item->update(['work_price_kopecks' => 350_000, 'market_sources' => [['title' => 'Прайс', 'url' => 'https://a.example.test', 'price_kopecks' => 350_000]]]);
        $this->assertSame(293_439, $resolver->unitPrice($item->fresh() ?? $item, '50'));
        $this->assertFalse($resolver->isMarket($item->fresh() ?? $item, '50'));

        // Без нормы — по рынку.
        $noNorm = PriceItem::factory()->create(['gesn_code' => null, 'work_price_kopecks' => 350_000, 'work_price_is_market' => true]);
        $this->assertSame(350_000, $resolver->unitPrice($noNorm, '50'));
        $this->assertTrue($resolver->isMarket($noNorm, '50'));

        // Вписали свою — она главнее и нормы, и рынка. Сохранение без смены цены её не делает ручной.
        $admin = User::factory()->admin()->create();
        $form = ['section' => $item->section->value, 'name' => $item->name, 'unit' => $item->unit, 'gesn_code' => '10-08-002-02', 'keywords' => $item->keywords, 'is_active' => '1'];
        $this->actingAs($admin)->put('/prices/'.$item->id, $form + ['price_rubles' => '3500'])->assertRedirect();
        $this->assertTrue($item->refresh()->work_price_is_market);
        $this->actingAs($admin)->put('/prices/'.$item->id, $form + ['price_rubles' => '1000'])->assertRedirect();
        $this->assertFalse($item->refresh()->work_price_is_market);
        $this->assertSame(100_000, $resolver->unitPrice($item, '50'));
    }

    public function test_seeder_keeps_manual_price_and_fills_empty_one(): void
    {
        $own = PriceItem::factory()->create(['name' => 'Тестовый монтаж шинопровода', 'unit' => 'м', 'work_price_kopecks' => 90_000]);
        $file = database_path(MarketPriceSeeder::FILE);
        $backup = is_file($file) ? (string) file_get_contents($file) : null;
        file_put_contents($file, (string) json_encode(['items' => [
            [
                'name' => 'Тестовый монтаж шинопровода', 'unit' => 'м', 'section' => 'electric', 'keywords' => 'шинопровод',
                'checked_at' => '2026-11-25',
                'sources' => [['title' => 'Прайс', 'url' => 'https://a.example.test', 'price_kopecks' => 120_000, 'note' => 'с НДС']],
            ],
            [
                'name' => 'Тестовый токосъёмник', 'unit' => 'шт', 'section' => 'electric', 'keywords' => 'токосъем',
                'checked_at' => '2026-11-25',
                'sources' => [['title' => 'Прайс', 'url' => 'https://b.example.test', 'price_kopecks' => 300_000]],
            ],
            // Без источника с https и ценой — пропускается.
            ['name' => 'Пустая', 'unit' => 'шт', 'section' => 'electric', 'keywords' => 'пуст', 'checked_at' => '2026-11-25',
                'sources' => [['title' => 'x', 'url' => 'http://x.test', 'price_kopecks' => 1]]],
        ]], JSON_UNESCAPED_UNICODE));

        try {
            $this->seed(MarketPriceSeeder::class);
            // Вписанная вручную цена главнее рынка (решение 04.12.2026): 900 ₽ остаются.
            $this->assertSame(90_000, PriceItem::query()->where('name', 'Тестовый монтаж шинопровода')->value('work_price_kopecks'));
            // Повторная выкладка без новой проверки тоже ничего не трогает.
            PriceItem::query()->where('name', 'Тестовый монтаж шинопровода')->update(['work_price_kopecks' => 100_000]);
            $this->seed(MarketPriceSeeder::class);
            $this->assertSame(100_000, PriceItem::query()->where('name', 'Тестовый монтаж шинопровода')->value('work_price_kopecks'));
            PriceItem::query()->where('name', 'Тестовый монтаж шинопровода')->update(['work_price_kopecks' => 120_000]);
        } finally {
            $backup === null ? unlink($file) : file_put_contents($file, $backup);
        }

        $own->refresh();
        $this->assertSame(120_000, $own->work_price_kopecks);
        $this->assertSame(120_000, $own->marketPriceKopecks());

        $created = PriceItem::query()->where('name', 'Тестовый токосъёмник')->sole();
        $this->assertSame(PriceSection::Electric, $created->section);
        $this->assertSame(300_000, $created->work_price_kopecks);
        $this->assertSame(300_000, $created->marketPriceKopecks());
        $this->assertSame('2026-11-25', $created->market_checked_at?->toDateString());
        $this->assertSame(0, PriceItem::query()->where('name', 'Пустая')->count());
    }

    public function test_market_updates_market_price_and_hints_when_manual_is_far_below(): void
    {
        Storage::fake('local');
        $market = PriceItem::factory()->create(['name' => 'Тестовая рыночная', 'unit' => 'м', 'work_price_kopecks' => 10_000, 'work_price_is_market' => true]);
        $cheap = PriceItem::factory()->create(['name' => 'Тестовая дешёвая', 'unit' => 'м', 'work_price_kopecks' => 20_000, 'work_price_is_market' => false]);
        $file = database_path(MarketPriceSeeder::FILE);
        $backup = is_file($file) ? (string) file_get_contents($file) : null;
        $entry = fn (string $name, int $price): array => [
            'name' => $name, 'unit' => 'м', 'section' => 'electric', 'keywords' => 'тестов', 'checked_at' => '2026-12-04',
            'sources' => [['title' => 'Прайс', 'url' => 'https://a.example.test', 'price_kopecks' => $price]],
        ];
        file_put_contents($file, (string) json_encode(['items' => [$entry('Тестовая рыночная', 15_000), $entry('Тестовая дешёвая', 35_000)]], JSON_UNESCAPED_UNICODE));

        try {
            $this->seed(MarketPriceSeeder::class);
        } finally {
            $backup === null ? unlink($file) : file_put_contents($file, $backup);
        }

        $this->assertSame(15_000, $market->refresh()->work_price_kopecks);
        $this->assertSame(20_000, $cheap->refresh()->work_price_kopecks);
        $hint = OwnerMessage::query()->sole();
        $this->assertStringContainsString('Тестовая дешёвая', (string) $hint->text);
        $this->assertStringNotContainsString('Тестовая рыночная', (string) $hint->text);
    }

    public function test_price_gaps_list_names_only(): void
    {
        $empty = PriceItem::factory()->create(['name' => 'Тестовый токосъёмник', 'unit' => 'шт', 'work_price_kopecks' => null, 'gesn_code' => null, 'market_sources' => null]);
        PriceItem::factory()->create(['name' => 'С ценой', 'work_price_kopecks' => 1_000]);
        EstimateLine::factory()->count(2)->create(['price_item_id' => $empty->id, 'match' => LineMatch::Auto]);
        EstimateLine::factory()->create(['name' => 'Монтаж секции шинопровода', 'unit' => 'шт', 'price_item_id' => null, 'match' => LineMatch::Auto]);
        EstimateLine::factory()->create(['name' => 'ЭКСПЛИКАЦИЯ', 'unit' => 'шт', 'price_item_id' => null, 'match' => LineMatch::Auto]);

        $response = $this->getJson('/api/price-gaps')->assertOk();

        // Сверху — позиция без цены, по которой больше всего строк смет.
        $this->assertSame(['name' => 'Тестовый токосъёмник', 'unit' => 'шт', 'section' => 'fire', 'keywords' => 'извещател дым', 'lines' => 2], $response->json('items_without_price.0'));
        $names = array_column((array) $response->json('items_without_price'), 'name');
        $this->assertNotContains('С ценой', $names);
        // Очередь пересмотра — все позиции, без цен.
        $this->assertContains('С ценой', array_column((array) $response->json('items_to_review'), 'name'));
        $this->assertArrayNotHasKey('work_price_kopecks', (array) $response->json('items_to_review.0'));
        // Несопоставленные работы — без мусора разбора и без ссылок на тендеры.
        $this->assertSame([['name' => 'Монтаж секции шинопровода', 'unit' => 'шт', 'count' => 1]], $response->json('unmatched_lines'));
    }

    public function test_prices_page_shows_market_sources(): void
    {
        PriceItem::factory()->create([
            'name' => 'Тестовый токосъёмник', 'unit' => 'шт', 'work_price_kopecks' => null, 'gesn_code' => null,
            'market_sources' => [['title' => 'Прайс подрядчика', 'url' => 'https://a.example.test/price', 'price_kopecks' => 300_000]],
            'market_checked_at' => '2026-11-25',
        ]);

        $this->actingAs(User::factory()->admin()->create())->get('/prices')
            ->assertOk()
            ->assertSee('рынок ≈ 3000 ₽/шт')
            ->assertSee('Рынок берётся, только если нормы ГЭСН нет')
            ->assertSee('https://a.example.test/price')
            ->assertSee('проверено 25.11.2026');
    }
}
