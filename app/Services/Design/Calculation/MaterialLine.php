<?php

declare(strict_types=1);

namespace App\Services\Design\Calculation;

/** Строка ведомости материалов: код связывает её со справочником, где ссылки и цены. */
final readonly class MaterialLine
{
    public function __construct(
        public string $code,
        public string $name,
        public string $unit,
        public int $quantityMilli,
    ) {}

    public function quantity(): float
    {
        return $this->quantityMilli / 1000;
    }
}
