<?php

declare(strict_types=1);

namespace App\Enums;

/** Способ скрытой прокладки — от вида работ (решение владельца 04.12.2026). */
enum MountingMethod: string
{
    /** Новое строительство: кабель на скобах по стене до штукатурки, штробления нет. */
    case NewBuild = 'new';
    /** Ремонт: кабель в штрабе, штробление считается. */
    case Repair = 'repair';

    public function label(): string
    {
        return match ($this) {
            self::NewBuild => 'Новое строительство — кабель под штукатурку, без штробления',
            self::Repair => 'Ремонт — кабель в штрабе, со штроблением',
        };
    }
}
