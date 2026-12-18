<?php

declare(strict_types=1);

namespace App\Services\Estimates;

/**
 * Невозможное количество в одной строке — ошибка разбора, а не объём работ.
 *
 * 18.12.2026 в сметах ДТСЗН кабель прочитался как «60 265 130 м» (склеились цифры
 * соседних колонок), и просчёт вышел 229 млрд ₽ при контракте на 30 млн ₽. Такие строки
 * не считаем, а показываем в «Не посчитано» — проверить количество вручную.
 */
class QuantitySanity
{
    /** 100 км в одной строке: больше не бывает даже на крупном объекте. */
    public const MAX_LENGTH_MILLI = 100_000 * 1000;

    /** 50 000 штук (или единиц иного рода) в одной строке. */
    public const MAX_OTHER_MILLI = 50_000 * 1000;

    public function __construct(
        private readonly UnitNormalizer $units,
    ) {}

    public function isImpossible(int $quantityMilli, ?string $unit): bool
    {
        $kind = $this->units->parse($unit)['kind'] ?? null;

        return $quantityMilli > ($kind === UnitNormalizer::LENGTH ? self::MAX_LENGTH_MILLI : self::MAX_OTHER_MILLI);
    }
}
