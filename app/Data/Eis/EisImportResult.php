<?php

declare(strict_types=1);

namespace App\Data\Eis;

use App\Enums\EisSource;
use Illuminate\Support\Carbon;

/** Итог сбора одного региона за один день: контракты или извещения о закупках. */
final readonly class EisImportResult
{
    public function __construct(
        public string $regionCode,
        public Carbon $date,
        public int $archives,
        public int $files,
        public int $parsed,
        public int $matched,
        public int $saved,
        public EisSource $source = EisSource::Contracts,
    ) {}
}
