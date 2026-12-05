<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Models\Material;
use App\Services\Design\Calculation\MaterialLine;

/** Строка ведомости материалов с ценой: сумма null — цены пока нет. */
final readonly class MaterialRow
{
    public function __construct(
        public MaterialLine $line,
        public Material $material,
        public ?MaterialPrice $price,
        public ?int $sumKopecks,
    ) {}
}
