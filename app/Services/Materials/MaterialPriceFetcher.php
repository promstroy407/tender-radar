<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Models\MaterialOffer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Carbon;

/**
 * Открывает страницу товара и записывает цену. Не получилось — прежняя цена остаётся,
 * а в ошибке понятно, что случилось: на странице её показывают рядом с ценой.
 */
class MaterialPriceFetcher
{
    private const string USER_AGENT = 'Mozilla/5.0 (compatible; TenderRadar/1.0; +https://tender.es12.ru)';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly PagePriceExtractor $extractor,
    ) {}

    /** true — цену удалось взять. */
    public function refresh(MaterialOffer $offer): bool
    {
        $error = null;
        $price = null;
        try {
            $response = $this->http
                ->withHeaders(['User-Agent' => self::USER_AGENT, 'Accept-Language' => 'ru-RU,ru;q=0.9'])
                ->timeout(20)
                ->get($offer->url);
            if (! $response->successful()) {
                $error = 'Сайт ответил ошибкой '.$response->status().($response->status() === 403 ? ' — похоже, не пускает робота' : '').'.';
            } else {
                $price = $this->extractor->extract($response->body());
                $error = $price === null ? 'Страница открылась, но цены на ней нет (товар закончился или ссылка не на товар).' : null;
            }
        } catch (ConnectionException) {
            $error = 'Сайт не открылся за 20 секунд.';
        }

        $now = Carbon::now();
        $offer->forceFill(['checked_at' => $now, 'error' => $error]);
        if ($price !== null) {
            $offer->forceFill(['price_kopecks' => $price, 'priced_at' => $now]);
        }
        $offer->save();

        return $price !== null;
    }
}
