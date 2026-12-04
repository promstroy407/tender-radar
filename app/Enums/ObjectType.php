<?php

declare(strict_types=1);

namespace App\Enums;

enum ObjectType: string
{
    case House = 'house';
    case Flat = 'flat';

    public function label(): string
    {
        return match ($this) {
            self::House => 'Частный дом',
            self::Flat => 'Квартира',
        };
    }
}
