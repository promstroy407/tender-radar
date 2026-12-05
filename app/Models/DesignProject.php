<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MountingMethod;
use App\Enums\ObjectType;
use App\Enums\StoveType;
use App\Enums\SupplyPhases;
use Database\Factories\DesignProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Проект электрики объекта (раздел «Проект»): исходные данные и этажи с расстановкой.
 *
 * @property int $id
 * @property string $name
 * @property string|null $customer
 * @property ObjectType $object_type
 * @property MountingMethod $mounting
 * @property StoveType $stove
 * @property SupplyPhases $phases
 * @property int $allowed_power_w
 * @property bool $low_current
 * @property int|null $user_id
 * @property int|null $estimate_id последний расчёт калькулятора с объёмами проекта
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, DesignFloor> $floors
 * @property-read Estimate|null $estimate
 * @property-read Collection<int, DesignDocument> $documents
 */
#[Fillable(['name', 'customer', 'object_type', 'mounting', 'stove', 'phases', 'allowed_power_w', 'low_current', 'user_id', 'estimate_id'])]
class DesignProject extends Model
{
    /** @use HasFactory<DesignProjectFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'object_type' => ObjectType::class,
            'mounting' => MountingMethod::class,
            'stove' => StoveType::class,
            'phases' => SupplyPhases::class,
            'allowed_power_w' => 'integer',
            'low_current' => 'boolean',
        ];
    }

    /**
     * @return HasMany<DesignFloor, $this>
     */
    public function floors(): HasMany
    {
        return $this->hasMany(DesignFloor::class)->orderBy('position');
    }

    /**
     * @return BelongsTo<Estimate, $this>
     */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    /**
     * @return HasMany<DesignDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(DesignDocument::class)->orderBy('id');
    }
}
