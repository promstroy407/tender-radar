<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ContractKind;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Deal;
use App\Models\Offer;
use App\Models\Region;
use App\Models\User;
use App\Services\AutoOfferSelector;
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

        $big = Contract::factory()->hot()->create($fresh + ['subject' => 'Крупный генподряд', 'amount_kopecks' => 900_000_000]);
        $profile = Contract::factory()->create($fresh + ['subject' => 'Профильный', 'amount_kopecks' => 200_000_000]);

        // Мимо: старый, не рабочий регион, ниже порога, без почты, увлажнение, без разделов.
        Contract::factory()->create(['region_code' => $region->code, 'signed_at' => '2026-12-05', 'subject' => 'Старый']);
        Contract::factory()->create(['region_code' => $off->code, 'signed_at' => '2026-12-15', 'subject' => 'Чужой регион']);
        Contract::factory()->create($fresh + ['subject' => 'Мелкий', 'amount_kopecks' => 50_000_000]);
        Contract::factory()->create($fresh + ['subject' => 'Без почты', 'company_id' => Company::factory()->create(['email' => null])->id]);
        Contract::factory()->create($fresh + ['subject' => 'Увлажнение', 'kind' => ContractKind::Humidification]);
        Contract::factory()->create($fresh + ['subject' => 'Без разделов', 'sections' => []]);

        // Мимо: по контракту уже есть сделка (в том числе «не наше»).
        $withDeal = Contract::factory()->create($fresh + ['subject' => 'Со сделкой']);
        Deal::factory()->tender()->create(['contract_id' => $withDeal->id]);

        // Мимо: этому победителю писали 10 дней назад по другому контракту.
        $written = Company::factory()->create();
        $old = Contract::factory()->create(['region_code' => $region->code, 'company_id' => $written->id, 'signed_at' => '2026-11-20']);
        Offer::factory()->create(['deal_id' => Deal::factory()->tender()->create(['contract_id' => $old->id])->id, 'sent_at' => '2026-12-08']);
        Contract::factory()->create($fresh + ['subject' => 'Писали недавно', 'company_id' => $written->id]);

        // Два контракта одного победителя — одно письмо, по большему.
        Contract::factory()->create($fresh + ['subject' => 'Тот же победитель, меньше', 'company_id' => $big->company_id, 'amount_kopecks' => 150_000_000]);

        $candidates = $this->app->make(AutoOfferSelector::class)->candidates(Carbon::now());

        // Сначала крупные.
        $this->assertSame(['Крупный генподряд', 'Профильный'], $candidates->pluck('subject')->all());
        $this->assertSame(['Крупный генподряд'], $this->app->make(AutoOfferSelector::class)->candidates(Carbon::now(), 1)->pluck('subject')->all());
        $this->assertSame([$big->id, $profile->id], $candidates->pluck('id')->all());
    }

    public function test_preview_page_lists_candidates_and_sends_nothing(): void
    {
        $region = Region::factory()->create(['is_enabled' => true, 'min_amount_kopecks' => 0]);
        $contract = Contract::factory()->hot()->create([
            'region_code' => $region->code, 'signed_at' => '2026-12-16',
            'subject' => 'Капитальный ремонт здания школы по адресу: г. Москва, ул. Примерная, д. 1',
        ]);

        $this->actingAs(User::factory()->admin()->create())->get('/auto-offers')
            ->assertOk()
            ->assertSee('Прошли отбор: 1')
            ->assertSee('УШЛО БЫ СЕГОДНЯ')
            ->assertSee((string) $contract->company->email)
            // Тема — с коротким названием, без адреса.
            ->assertSee('Тема письма: Капитальный ремонт здания школы — электромонтаж');

        $this->assertSame(0, Offer::query()->count());
        $this->actingAs(User::factory()->create())->get('/auto-offers')->assertForbidden();
    }
}
