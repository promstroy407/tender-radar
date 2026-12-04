<?php

declare(strict_types=1);

namespace App\Enums;

/** Ввод: однофазный 230 В или трёхфазный 400 В (решение владельца 04.12.2026 — сразу оба). */
enum SupplyPhases: int
{
    case Single = 1;
    case Three = 3;

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Однофазный, 230 В',
            self::Three => 'Трёхфазный, 400 В',
        };
    }
}
