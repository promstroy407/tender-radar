<?php

declare(strict_types=1);

namespace App\Services\Estimates;

use App\Enums\PriceSection;
use App\Models\PriceItem;

/**
 * Итоги быстрой сметы: только работы (материалы считаются отдельно).
 * Если есть нормативная смета заказчика — работы берутся из неё (она уже охватывает
 * объём проекта); иначе — позиции ведомостей и проекта по нормативам.
 * Всё в копейках, процент — в десятых долях.
 */
final readonly class EstimateSummary
{
    /**
     * @param  list<array{section: PriceSection, kopecks: int, lines: int}>  $sections  работы по разделам, крупные сверху
     * @param  list<array{name: string, quantity_milli: int, unit: string|null, kopecks: int, market: bool}>  $topLines  самые дорогие работы; market — цена рыночная (оценка)
     * @param  list<array{name: string, quantity_milli: int, unit: string|null, price_item: PriceItem|null}>  $unpriced  что не посчитано; price_item — есть в прайсе, но без цены
     */
    public function __construct(
        public int $normativeKopecks,
        public int $normativeFiles,
        public int $priceListKopecks,
        public int $contractKopecks,
        public int $linesTotal,
        public int $linesPriced,
        public int $linesMarket,
        public int $marketKopecks,
        public int $linesUnmatched,
        public int $linesNoPrice,
        public int $linesSkipped,
        public int $linesSuspicious = 0,
        public array $sections = [],
        public array $topLines = [],
        public array $unpriced = [],
    ) {}

    /** Работы: по смете заказчика, если она есть, иначе — наш просчёт по позициям. */
    public function workKopecks(): int
    {
        return $this->normativeFiles > 0 ? $this->normativeKopecks : $this->priceListKopecks;
    }

    public function fromCustomerEstimate(): bool
    {
        return $this->normativeFiles > 0;
    }

    /** Есть что показать: нормативная смета или позиции из ведомостей. */
    public function hasData(): bool
    {
        return $this->normativeFiles > 0 || $this->linesTotal > 0;
    }

    /** Работы от суммы контракта (она включает и материалы), в десятых процента (523 = 52,3 %). null — сравнивать не с чем. */
    public function shareOfContractPermille(): ?int
    {
        if ($this->contractKopecks <= 0 || $this->workKopecks() === 0) {
            return null;
        }

        return intdiv($this->workKopecks() * 1000 + intdiv($this->contractKopecks, 2), $this->contractKopecks);
    }

    public function shareLabel(): ?string
    {
        $permille = $this->shareOfContractPermille();

        return $permille === null ? null : intdiv($permille, 10).','.($permille % 10).' %';
    }
}
