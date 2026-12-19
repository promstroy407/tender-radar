<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ContractKind;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Deal;
use App\Models\Estimate;
use App\Models\EstimateFile;
use App\Models\EstimateLine;
use App\Models\Offer;
use App\Models\PriceItem;
use App\Models\Region;
use App\Models\User;
use App\Services\AutoOfferSelector;
use App\Services\Estimates\EstimateCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AutoOfferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_only_strictly_selected_contracts_are_candidates(): void
    {
        $region = Region::factory()->create(['is_enabled' => true, 'min_amount_kopecks' => 100_000_000]);
        $off = Region::factory()->create(['is_enabled' => false, 'min_amount_kopecks' => 0]);
        $fresh = ['region_code' => $region->code, 'signed_at' => '2026-12-15'];

        $big = $this->withProject(Contract::factory()->hot()->create($fresh + ['subject' => 'Крупный генподряд', 'amount_kopecks' => 900_000_000]));
        $profile = $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Профильный', 'amount_kopecks' => 200_000_000]));

        // Мимо: нет проекта и сметы; есть документация, но наших работ в ней не нашлось.
        Contract::factory()->create($fresh + ['subject' => 'Без проекта', 'amount_kopecks' => 800_000_000]);
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Не наше в смете', 'amount_kopecks' => 700_000_000]), matched: false);

        // Мимо: старый, не рабочий регион, ниже порога, без почты, увлажнение, без разделов.
        $this->withProject(Contract::factory()->create(['region_code' => $region->code, 'signed_at' => '2026-12-05', 'subject' => 'Старый']));
        $this->withProject(Contract::factory()->create(['region_code' => $off->code, 'signed_at' => '2026-12-15', 'subject' => 'Чужой регион']));
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Мелкий', 'amount_kopecks' => 50_000_000]));
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Без почты', 'company_id' => Company::factory()->create(['email' => null])->id]));
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Увлажнение', 'kind' => ContractKind::Humidification]));
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Без разделов', 'sections' => []]));

        // Мимо: по контракту уже есть сделка (в том числе «не наше»).
        $withDeal = $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Со сделкой']));
        Deal::factory()->tender()->create(['contract_id' => $withDeal->id]);

        // Мимо: этому победителю писали 10 дней назад по другому контракту.
        $written = Company::factory()->create();
        $old = Contract::factory()->create(['region_code' => $region->code, 'company_id' => $written->id, 'signed_at' => '2026-11-20']);
        Offer::factory()->create(['deal_id' => Deal::factory()->tender()->create(['contract_id' => $old->id])->id, 'sent_at' => '2026-12-08']);
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Писали недавно', 'company_id' => $written->id]));

        // Мимо: просчёт неправдоподобный — 2 наши позиции; работы дороже всего контракта.
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Две позиции', 'amount_kopecks' => 600_000_000]), lines: 2);
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Наших работ меньше 400 тысяч', 'amount_kopecks' => 600_000_000]), quantityMilli: 10_000);
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Работы дороже контракта', 'amount_kopecks' => 150_000_000]), quantityMilli: 4_000_000);

        // Два контракта одного победителя — одно письмо, по большему.
        $this->withProject(Contract::factory()->create($fresh + ['subject' => 'Тот же победитель, меньше', 'company_id' => $big->company_id, 'amount_kopecks' => 150_000_000]));

        $candidates = $this->app->make(AutoOfferSelector::class)->candidates(Carbon::now());

        // Сначала крупные.
        $this->assertSame(['Крупный генподряд', 'Профильный'], $candidates->pluck('subject')->all());
        $this->assertSame(['Крупный генподряд'], $this->app->make(AutoOfferSelector::class)->candidates(Carbon::now(), 1)->pluck('subject')->all());
        $this->assertSame([$big->id, $profile->id], $candidates->pluck('id')->all());
    }

    public function test_impossible_quantity_is_not_counted_but_listed_for_check(): void
    {
        // «60 265 130 м» кабеля — склеились цифры соседних колонок (сметы ДТСЗН, 18.12.2026).
        $contract = Contract::factory()->create(['amount_kopecks' => 3_000_000_000]);
        $estimate = Estimate::factory()->create(['contract_id' => $contract->id]);
        $file = EstimateFile::factory()->create(['estimate_id' => $estimate->id]);
        $cable = PriceItem::factory()->create(['unit' => 'м', 'gesn_code' => null, 'work_price_kopecks' => 50_000, 'work_price_is_market' => false]);
        EstimateLine::factory()->create(['estimate_file_id' => $file->id, 'estimate_id' => $estimate->id, 'name' => 'Кабель ВВГнг(A)-FRLS 4х6', 'unit' => 'м', 'quantity_milli' => 60_265_130_000, 'price_item_id' => $cable->id]);
        EstimateLine::factory()->create(['estimate_file_id' => $file->id, 'estimate_id' => $estimate->id, 'position' => 2, 'name' => 'Кабель ВВГнг(A)-LS 3х2,5', 'unit' => 'м', 'quantity_milli' => 60_000, 'price_item_id' => $cable->id]);

        $summary = $this->app->make(EstimateCalculator::class)->summarize($estimate, $estimate->lines()->with('priceItem')->get());

        $this->assertSame(1, $summary->linesSuspicious);
        $this->assertSame(1, $summary->linesPriced);
        $this->assertSame(3_000_000, $summary->priceListKopecks);
        $this->assertSame(['Кабель ВВГнг(A)-FRLS 4х6 — проверить количество'], array_column($summary->unpriced, 'name'));
    }

    public function test_preview_page_lists_candidates_and_sends_nothing(): void
    {
        $region = Region::factory()->create(['is_enabled' => true, 'min_amount_kopecks' => 0]);
        $contract = $this->withProject(Contract::factory()->hot()->create([
            'region_code' => $region->code, 'signed_at' => '2026-12-16',
            'subject' => 'Капитальный ремонт здания школы по адресу: г. Москва, ул. Примерная, д. 1',
        ]));

        $this->actingAs(User::factory()->admin()->create())->get('/auto-offers')
            ->assertOk()
            ->assertSee('Прошли отбор: 1')
            ->assertSee('УШЛО БЫ СЕГОДНЯ')
            ->assertSee((string) $contract->company->email)
            // Тема — с коротким названием, без адреса.
            ->assertSee('Тема письма: Капитальный ремонт здания школы — электромонтаж')
            ->assertSee('Наш просчёт работ:');

        $this->assertSame(0, Offer::query()->count());
        $this->actingAs(User::factory()->create())->get('/auto-offers')->assertForbidden();
    }

    /**
     * Документация загружена в смету, и в ней нашлись наши работы из прайса:
     * $lines строк по 120 шт × 760 ₽ = 91 200 ₽ каждая (5 строк — 456 000 ₽, выше порога 400 000 ₽).
     */
    private function withProject(Contract $contract, bool $matched = true, int $lines = 5, int $quantityMilli = 120_000): Contract
    {
        $estimate = Estimate::factory()->create(['contract_id' => $contract->id]);
        $file = EstimateFile::factory()->create(['estimate_id' => $estimate->id]);
        $item = PriceItem::factory()->create(['unit' => 'шт', 'gesn_code' => null, 'work_price_kopecks' => 76_000, 'work_price_is_market' => false]);
        for ($i = 1; $i <= $lines; $i++) {
            EstimateLine::factory()->create([
                'estimate_file_id' => $file->id,
                'estimate_id' => $estimate->id,
                'position' => $i,
                'name' => 'Извещатель пожарный дымовой, строка '.$i,
                'unit' => 'шт',
                'quantity_milli' => $quantityMilli,
                'price_item_id' => $matched ? $item->id : null,
            ]);
        }

        return $contract;
    }
}
