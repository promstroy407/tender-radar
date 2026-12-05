<?php

declare(strict_types=1);

namespace App\Services\Design\Calculation;

/** Цвета групп: трассы — по назначению (свет красным, розетки синим), значки в редакторе — по номеру. */
final class GroupColors
{
    public const array COLORS = ['#b8860b', '#1565c0', '#6a1b9a', '#2e7d32', '#c62828', '#ef6c00', '#00838f', '#283593', '#558b2f', '#ad1457', '#00695c', '#4527a0', '#9e2a52'];

    /** Освещение — красным. */
    public const string LIGHT = '#c62828';

    /** Розетки и силовые линии — синим (владелец 05.12.2026). */
    public const string POWER = '#1565c0';

    /** Цвет трассы группы на плане и в списках: по назначению, а не по номеру. */
    public function route(GroupResult $group): string
    {
        return $group->kind === GroupKind::Light ? self::LIGHT : self::POWER;
    }

    /** Цвет значка устройства в редакторе по номеру группы — чтобы различать группы при расстановке. */
    public function for(int $group): string
    {
        return self::COLORS[($group - 1) % count(self::COLORS)];
    }

    /**
     * Ломаная трассы под прямыми углами: между точками — угол (сначала по горизонтали).
     *
     * @param  list<array{0: int, 1: int}>  $points
     */
    public function polyline(array $points): string
    {
        $out = [];
        $previous = null;
        foreach ($points as $point) {
            if ($previous !== null && $previous[0] !== $point[0] && $previous[1] !== $point[1]) {
                $out[] = $point[0].','.$previous[1];
            }
            $out[] = $point[0].','.$point[1];
            $previous = $point;
        }

        return implode(' ', $out);
    }
}
