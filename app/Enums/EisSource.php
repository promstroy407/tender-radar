<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Что собираем из ЕИС за регион и день: заключённые контракты (победители)
 * или извещения о новых закупках (заявки ещё принимаются).
 */
enum EisSource: string
{
    case Contracts = 'contracts';
    case Notices = 'notices';

    public function label(): string
    {
        return match ($this) {
            self::Contracts => 'контракты',
            self::Notices => 'закупки',
        };
    }
}
