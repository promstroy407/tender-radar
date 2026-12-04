<?php

declare(strict_types=1);

namespace App\Enums;

/** Плита — от неё зависит расчётная мощность жилья (СП 256.1325800, табл. 7.1). */
enum StoveType: string
{
    case Gas = 'gas';
    case Electric = 'electric';

    public function label(): string
    {
        return match ($this) {
            self::Gas => 'Газовая',
            self::Electric => 'Электрическая',
        };
    }
}
