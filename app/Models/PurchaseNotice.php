<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HumidificationType;
use App\Enums\ProcurementLaw;
use Carbon\CarbonInterface;
use Database\Factories\PurchaseNoticeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Извещение о закупке из ЕИС (победителя ещё нет): сейчас — только увлажнение воздуха.
 *
 * @property int $id
 * @property ProcurementLaw $law
 * @property string $purchase_number
 * @property int $version_number
 * @property string $region_code
 * @property string|null $placing_way
 * @property string $subject
 * @property string $customer_name
 * @property string|null $customer_inn
 * @property int|null $max_price_kopecks
 * @property Carbon $published_at
 * @property Carbon|null $submission_ends_at
 * @property string|null $contact_person
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string|null $delivery_place
 * @property Carbon $created_at когда извещение загружено в программу
 * @property Carbon $updated_at
 * @property-read Region $region
 * @property-read Contract|null $contract
 */
#[Fillable([
    'law', 'purchase_number', 'version_number', 'region_code', 'placing_way', 'subject', 'customer_name', 'customer_inn',
    'max_price_kopecks', 'published_at', 'submission_ends_at', 'contact_person', 'contact_email', 'contact_phone', 'delivery_place',
])]
class PurchaseNotice extends Model
{
    /** @use HasFactory<PurchaseNoticeFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Region, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_code', 'code');
    }

    /**
     * Контракт по этой закупке, когда он заключён: у контракта номер извещения — наш номер.
     *
     * @return HasOne<Contract, $this>
     */
    public function contract(): HasOne
    {
        return $this->hasOne(Contract::class, 'notification_number', 'purchase_number');
    }

    /** Заявки ещё принимаются. Срок не указан — считаем открытой. */
    public function isOpen(CarbonInterface $now): bool
    {
        return $this->submission_ends_at === null || $this->submission_ends_at->gte($now);
    }

    public function humidificationType(): HumidificationType
    {
        return HumidificationType::detect($this->subject);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'law' => ProcurementLaw::class,
            'version_number' => 'integer',
            'max_price_kopecks' => 'integer',
            'published_at' => 'datetime',
            'submission_ends_at' => 'datetime',
        ];
    }
}
