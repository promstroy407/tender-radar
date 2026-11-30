<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\HumidificationType;
use App\Enums\NoticeStatus;

/**
 * Параметры списка закупок, уже прошедшие валидацию.
 */
final readonly class PurchaseNoticeSearch
{
    public function __construct(
        public NoticeStatus $status = NoticeStatus::Open,
        public ?HumidificationType $humidificationType = null,
        public ?string $regionCode = null,
        public int $perPage = 20,
    ) {}

    public function withStatus(NoticeStatus $status): self
    {
        return new self($status, $this->humidificationType, $this->regionCode, $this->perPage);
    }
}
