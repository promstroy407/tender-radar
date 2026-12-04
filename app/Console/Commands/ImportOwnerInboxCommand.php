<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OwnerMessages\OwnerInbox;
use Illuminate\Console\Command;

/**
 * Каждую минуту: занести в очередь новые сообщения владельцу из «почтового ящика»
 * (ветка soobshcheniya, её распаковывает pull-deploy.sh).
 */
class ImportOwnerInboxCommand extends Command
{
    protected $signature = 'owner-messages:import';

    protected $description = 'Принять новые сообщения владельцу из почтового ящика (ветка soobshcheniya)';

    public function handle(OwnerInbox $inbox): int
    {
        $count = $inbox->import();
        if ($count > 0) {
            $this->line('Принято: '.$count);
        }

        return self::SUCCESS;
    }
}
