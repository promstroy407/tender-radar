<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Материал из ведомости проекта: кабель, автомат, розетка…
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $unit
 * @property int|null $manual_price_kopecks своя цена за единицу
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, MaterialOffer> $offers
 */
#[Fillable(['code', 'name', 'unit', 'manual_price_kopecks'])]
class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['manual_price_kopecks' => 'integer'];
    }

    /**
     * @return HasMany<MaterialOffer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(MaterialOffer::class);
    }
}
