<?php

declare(strict_types=1);

namespace App\Services\Design\Calculation;

/** Строка ведомости объёмов работ: название так, чтобы калькулятор нашёл её в прайсе. */
final readonly class WorkLine
{
    public function __construct(
        public string $name,
        public string $unit,
        public int $quantityMilli,
        public string $note = '',
    ) {}

    public function quantity(): float
    {
        return $this->quantityMilli / 1000;
    }
}
