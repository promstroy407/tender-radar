<?php

declare(strict_types=1);

namespace App\Data;

/** Итог загрузки базы партнёров из CSV. */
final readonly class PartnerImportResult
{
    public function __construct(
        public int $created,
        public int $updated,
        public int $skipped,
    ) {}
}
