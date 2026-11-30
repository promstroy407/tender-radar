<?php

declare(strict_types=1);

namespace App\Services\Estimates;

use App\Models\PriceItem;
use App\Services\Normatives\NormativePrice;
use App\Services\Normatives\NormativePricer;

/**
 * Цена работы за единицу позиции прайса в регионе тендера: ваша цена, вписанная вручную;
 * если её нет — большее из нормы (ГЭСН × ставка труда региона + НР + СП) и максимальной
 * рыночной цены (решения заказчика 26.11 и 30.11.2026).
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

    /** Цена взята с рынка (оценка): вашей ручной цены нет, а рынок не ниже нормы. */
    public function isMarket(PriceItem $item, string $region): bool
    {
        return $this->resolve($item, $region)[1];
    }

    /**
     * Ваша ручная цена главнее всего. Иначе — большее из нормы ГЭСН и рынка
     * (решение заказчика 30.11.2026: рынок не снижает цену ниже нормы).
     *
     * @return array{int|null, bool} цена и «взята с рынка»
     */
    private function resolve(PriceItem $item, string $region): array
    {
        if ($item->work_price_kopecks !== null && ! $item->work_price_is_market) {
            return [$item->work_price_kopecks, false];
        }

        $normative = $this->normative($item, $region)?->kopecksPerUnit;
        $market = max($item->work_price_kopecks ?? 0, $item->marketPriceKopecks() ?? 0);
        if ($market === 0) {
            return [$normative, false];
        }

        return $normative !== null && $normative >= $market ? [$normative, false] : [$market, true];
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
