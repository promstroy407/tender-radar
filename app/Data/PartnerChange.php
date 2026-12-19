<?php

declare(strict_types=1);

namespace App\Data;

use Illuminate\Support\Carbon;

/** Что меняется в карточке партнёра: напоминание и заметка. */
final readonly class PartnerChange
{
    public function __construct(
        public ?Carbon $remindOn,
        public ?string $note,
    ) {}
}
