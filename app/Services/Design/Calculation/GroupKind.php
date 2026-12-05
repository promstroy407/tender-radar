<?php

declare(strict_types=1);

namespace App\Services\Design\Calculation;

/** Назначение группы — от него зависят автомат, сечение и допустимая потеря напряжения. */
enum GroupKind: string
{
    case Light = 'light';
    case Sockets = 'sockets';
    case Stove = 'stove';

    public function label(): string
    {
        return match ($this) {
            self::Light => 'Освещение',
            self::Sockets => 'Розетки и силовые выводы',
            self::Stove => 'Электроплита',
        };
    }

    /** Наименьший номинал автомата, А: свет — 10, розетки — 16, плита — по току. */
    public function minBreakerA(): int
    {
        return match ($this) {
            self::Light => 10,
            self::Sockets => 16,
            self::Stove => 16,
        };
    }

    /** Наименьшее сечение жилы, мм²: свет — 1,5, остальное — 2,5. */
    public function minSectionMm2(): float
    {
        return $this === self::Light ? 1.5 : 2.5;
    }

    /** Допустимая потеря напряжения от ВРУ, %: СП 256.1325800.2016, п. 8.23 — свет 3, прочие 4. */
    public function dropLimitPercent(): float
    {
        return $this === self::Light ? 3.0 : 4.0;
    }

    /** Свет — простой автомат, розетки — дифавтомат 30 мА (ПУЭ 7.1.79), плита — дифавтомат. */
    public function needsRcd(): bool
    {
        return $this !== self::Light;
    }
}
