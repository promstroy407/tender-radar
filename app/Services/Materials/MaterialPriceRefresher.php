<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Models\MaterialOffer;
use App\Services\Sleeper;

/** Обновляет цены всех ссылок по очереди, с паузой — чтобы не нагружать сайты магазинов. */
class MaterialPriceRefresher
{
    private const int PAUSE_SECONDS = 3;

    public function __construct(
        private readonly MaterialPriceFetcher $fetcher,
        private readonly Sleeper $sleeper,
    ) {}

    /** @return array{ok: int, failed: int} */
    public function run(): array
    {
        $ok = 0;
        $failed = 0;
        $offers = MaterialOffer::query()->orderBy('id')->get();
        foreach ($offers->values() as $i => $offer) {
            if ($i > 0) {
                $this->sleeper->sleep(self::PAUSE_SECONDS);
            }
            $this->fetcher->refresh($offer) ? $ok++ : $failed++;
        }

        return ['ok' => $ok, 'failed' => $failed];
    }
}
