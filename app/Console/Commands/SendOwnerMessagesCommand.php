<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OwnerMessages\OwnerMessageService;
use Illuminate\Console\Command;

/**
 * Каждую минуту: отправить владельцу сообщения и напоминания, чей срок наступил,
 * и повторить неудачные (до трёх попыток).
 */
class SendOwnerMessagesCommand extends Command
{
    protected $signature = 'owner-messages:send';

    protected $description = 'Отправить владельцу в Telegram сообщения и напоминания, срок которых наступил';

    public function handle(OwnerMessageService $messages): int
    {
        $sent = 0;
        foreach ($messages->dueIds() as $id) {
            $sent += $messages->deliver($id) ? 1 : 0;
        }

        if ($sent > 0) {
            $this->line('Отправлено: '.$sent);
        }

        return self::SUCCESS;
    }
}
