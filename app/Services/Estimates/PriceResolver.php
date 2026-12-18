<?php

declare(strict_types=1);

namespace App\Services\Estimates;

use App\Models\PriceItem;
use App\Services\Normatives\NormativePrice;
use App\Services\Normatives\NormativePricer;

/**
 * Цена работы за единицу позиции прайса в регионе тендера: ваша цена, вписанная вручную;
 * если её нет — норма (ГЭСН × ставка труда региона + НР + СП); без нормы — максимальная
 * рыночная цена. Решение владельца 18.12.2026: рынок (квартирные прайсы) завышал
 * просчёт тендеров в разы, поэтому норма главнее рынка.
 */
class PriceResolver
{
    /** @var array<string, NormativePrice|null> */
    private array $normative = [];

    public function __construct(
        private readonly NormativePricer $pricer,
    ) {}

    public function unitPrice(PriceItem $item, string $region): ?int
    {
        return $this->resolve($item, $region)[0];
    }

    /** Цена взята с рынка (оценка): нет ни вашей ручной цены, ни нормы. */
    public function isMarket(PriceItem $item, string $region): bool
    {
        return $this->resolve($item, $region)[1];
    }

    /**
     * Ваша ручная цена главнее всего, затем норма ГЭСН, затем рынок.
     *
     * @return array{int|null, bool} цена и «взята с рынка»
     */
    private function resolve(PriceItem $item, string $region): array
    {
        if ($item->work_price_kopecks !== null && ! $item->work_price_is_market) {
            return [$item->work_price_kopecks, false];
        }

        $normative = $this->normative($item, $region)?->kopecksPerUnit;
        if ($normative !== null) {
            return [$normative, false];
        }

        $market = max($item->work_price_kopecks ?? 0, $item->marketPriceKopecks() ?? 0);

        return $market > 0 ? [$market, true] : [null, false];
    }

    public function normative(PriceItem $item, string $region): ?NormativePrice
    {
        $key = $item->id.'|'.$region;

        if (! array_key_exists($key, $this->normative)) {
            $this->normative[$key] = $this->pricer->price($item, $region);
        }

        return $this->normative[$key];
    }
}
