<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Materials\MaterialPriceRefresher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Цены материалов с сайтов магазинов — в фоне: по 3 секунды на ссылку. */
class RefreshMaterialPrices implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public int $uniqueFor = 1800;

    public function handle(MaterialPriceRefresher $refresher): void
    {
        $refresher->run();
    }
}
