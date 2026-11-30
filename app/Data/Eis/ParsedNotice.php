<?php

declare(strict_types=1);

namespace App\Data\Eis;

use Illuminate\Support\Carbon;

/**
 * Извещение о закупке 44-ФЗ (epNotification*2020), разобранное из XML.
 */
final readonly class ParsedNotice
{
    /**
     * @param  list<string>  $objectNames  наименования объектов закупки — для отбора по профилю
     */
    public function __construct(
        public string $purchaseNumber,
        public int $versionNumber,
        public string $subject,
        public ?string $placingWay,
        public string $customerName,
        public ?string $customerInn,
        public ?int $maxPriceKopecks,
        public Carbon $publishedAt,
        public ?Carbon $submissionEndsAt,
        public ?string $contactPerson,
        public ?string $contactEmail,
        public ?string $contactPhone,
        public ?string $deliveryPlace,
        public array $objectNames,
    ) {}
}
