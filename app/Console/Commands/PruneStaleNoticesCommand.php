<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PurchaseNoticeService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Ежедневно убирает закупки, приём заявок по которым закончился больше 30 дней назад. */
class PruneStaleNoticesCommand extends Command
{
    protected $signature = 'notices:prune-stale';

    protected $description = 'Удалить закупки, срок подачи заявок по которым прошёл больше 30 дней назад';

    public function handle(PurchaseNoticeService $notices): int
    {
        $deleted = $notices->pruneStale(Carbon::now());
        $this->info('Удалено устаревших закупок: '.$deleted);

        return self::SUCCESS;
    }
}
