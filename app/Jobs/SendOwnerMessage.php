<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\OwnerMessages\OwnerMessageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Сообщение «прямо сейчас» — сразу через очередь уведомлений. Повторы делает
 * ежеминутная команда owner-messages:send (до OwnerMessage::MAX_ATTEMPTS попыток).
 */
class SendOwnerMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $ownerMessageId,
    ) {
        $this->onQueue(NotifyNewLead::QUEUE);
    }

    public function handle(OwnerMessageService $messages): void
    {
        $messages->deliver($this->ownerMessageId);
    }
}
