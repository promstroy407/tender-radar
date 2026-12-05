<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Models\MaterialOffer;

/** Цена материала, по которой считаем, и откуда она. */
final readonly class MaterialPrice
{
    public function __construct(
        public int $unitKopecks,
        public string $source,
        public ?MaterialOffer $offer,
        public bool $stale,
    ) {}
}
