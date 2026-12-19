<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ContractKind;
use App\Enums\LineMatch;
use App\Models\Contract;
use App\Services\Estimates\EstimateCalculator;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Кому письмо победителю ушло бы автоматически (решение владельца 18.12.2026:
 * «нам не нужно количество, нам нужно качество» — отбор строгий).
 *
 * Все условия сразу:
 * - профильный контракт или генподряд с нашими разделами (пожарка тоже — 18.12);
 * - рабочий регион и сумма не меньше порога региона (как в ленте);
 * - подписан не раньше FRESH_DAYS дней назад — подрядчика ещё ищут;
 * - у победителя есть почта;
 * - по контракту нет сделки и письма (в том числе «не наше»);
 * - этому победителю не писали последние COMPANY_PAUSE_DAYS дней;
 * - наших работ по просчёту не меньше MIN_WORKS_KOPECKS.
 * Сначала крупные: при дневном лимите письма уходят по самым большим контрактам.
 */
class AutoOfferSelector
{
    public const FRESH_DAYS = 7;

    public const COMPANY_PAUSE_DAYS = 30;

    public const MIN_PRICED_LINES = 5;

    /** Наших работ по просчёту не меньше 400 000 ₽ — мелкие объекты не берём (владелец 19.12.2026). */
    public const MIN_WORKS_KOPECKS = 40_000_000;

    public function __construct(
        private readonly EstimateCalculator $calculator,
    ) {}

    /**
     * @return Collection<int, Contract>
     */
    public function candidates(CarbonInterface $now, ?int $limit = null): Collection
    {
        $query = Contract::query()
            ->with(['company', 'region', 'estimate'])
            ->whereIn('kind', [ContractKind::Profile, ContractKind::General])
            ->whereJsonLength('sections', '>', 0)
            ->whereHas('region', fn (Builder $region): Builder => $region->where('is_enabled', true)
                ->whereColumn('contracts.amount_kopecks', '>=', 'regions.min_amount_kopecks'))
            ->where('signed_at', '>=', $now->copy()->startOfDay()->subDays(self::FRESH_DAYS))
            ->whereHas('company', fn (Builder $company): Builder => $company->whereNotNull('email')->where('email', 'like', '%@%'))
            ->whereHas('estimate.files')
            ->whereHas('estimate.lines', fn (Builder $line): Builder => $line->whereNotNull('price_item_id')
                ->where('match', '!=', LineMatch::Skip))
            ->whereDoesntHave('deal')
            ->whereDoesntHave('offer')
            ->whereDoesntHave('company.contracts.offer', fn (Builder $offer): Builder => $offer
                ->where('sent_at', '>=', $now->copy()->subDays(self::COMPANY_PAUSE_DAYS)))
            ->orderByDesc('amount_kopecks')
            ->orderByDesc('id');

        // Один победитель — одно письмо за раз, даже если он выиграл несколько контрактов.
        $contracts = $query->get()
            ->filter(fn (Contract $contract): bool => $this->plausible($contract))
            ->unique('company_id')
            ->values();

        return $limit !== null ? $contracts->take($limit)->values() : $contracts;
    }

    private function plausible(Contract $contract): bool
    {
        if ($contract->estimate === null) {
            return false;
        }

        $summary = $this->calculator->summarize($contract->estimate, $contract->estimate->lines()->with('priceItem')->get());

        return $summary->linesPriced >= self::MIN_PRICED_LINES
            && $summary->priceListKopecks >= self::MIN_WORKS_KOPECKS
            && $summary->priceListKopecks <= $contract->amount_kopecks;
    }
}
