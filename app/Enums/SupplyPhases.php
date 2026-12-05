<?php

declare(strict_types=1);

namespace App\Enums;

/** Ввод: однофазный 220 В или трёхфазный 380 В (решения владельца 04.12 и 05.12.2026). */
enum SupplyPhases: int
{
    case Single = 1;
    case Three = 3;

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Однофазный, 220 В',
            self::Three => 'Трёхфазный, 380 В',
        };
    }
}
