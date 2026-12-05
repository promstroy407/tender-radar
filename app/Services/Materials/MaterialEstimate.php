<?php

declare(strict_types=1);

namespace App\Services\Materials;

/** Материалы проекта с ценами и итог: итог — только по строкам с ценой. */
final readonly class MaterialEstimate
{
    /**
     * @param  list<MaterialRow>  $rows
     */
    public function __construct(
        public array $rows,
        public int $totalKopecks,
        public int $unpriced,
    ) {}
}
