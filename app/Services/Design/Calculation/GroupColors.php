<?php

declare(strict_types=1);

namespace App\Services\Design\Calculation;

/** Цвета групп на плане: одинаковые в редакторе, на странице проекта и в листах. */
final class GroupColors
{
    public const array COLORS = ['#b8860b', '#1565c0', '#6a1b9a', '#2e7d32', '#c62828', '#ef6c00', '#00838f', '#283593', '#558b2f', '#ad1457', '#00695c', '#4527a0', '#9e2a52'];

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
