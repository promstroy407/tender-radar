<?php

declare(strict_types=1);

namespace App\Enums;

/** Закупка: заявки ещё принимаются или срок подачи уже прошёл (видны 30 дней). */
enum NoticeStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Идёт приём заявок',
            self::Closed => 'Приём завершён',
        };
    }
}
