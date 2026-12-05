<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Enums\MaterialStore;
use App\Models\Material;
use App\Models\MaterialOffer;
use Illuminate\Support\Carbon;

/**
 * Какой ценой считать материал: первый магазин по приоритету, где цена есть
 * (Леман ПРО → ВсеИнструменты → ЭТМ), иначе своя цена. Без наценки (решение 04.12.2026).
 */
class MaterialPricing
{
    /** Цена старше этого числа дней помечается как «давно не обновлялась». */
    private const int STALE_DAYS = 14;

    public function price(Material $material): ?MaterialPrice
    {
        foreach (MaterialStore::cases() as $store) {
            $offer = $material->offers->first(fn (MaterialOffer $offer): bool => $offer->store === $store);
            $unit = $offer?->unitPriceKopecks();
            if ($offer !== null && $unit !== null) {
                $stale = $offer->priced_at === null || $offer->priced_at->lt(Carbon::now()->subDays(self::STALE_DAYS));

                return new MaterialPrice($unit, $store->label(), $offer, $stale);
            }
        }

        if ($material->manual_price_kopecks !== null) {
            return new MaterialPrice($material->manual_price_kopecks, 'своя цена', null, false);
        }

        return null;
    }

    /**
     * Сумма за количество, копейки, с округлением до копейки один раз — от цены упаковки,
     * чтобы не накапливать ошибку округления цены за метр.
     */
    public function sum(MaterialPrice $price, int $quantityMilli): int
    {
        $offer = $price->offer;
        if ($offer !== null && $offer->price_kopecks !== null && $offer->pack_milli > 0) {
            return intdiv($offer->price_kopecks * $quantityMilli * 2 + $offer->pack_milli, $offer->pack_milli * 2);
        }

        return intdiv($price->unitKopecks * $quantityMilli * 2 + 1000, 2000);
    }
}
