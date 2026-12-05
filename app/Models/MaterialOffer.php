<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MaterialStore;
use Database\Factories\MaterialOfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Товар в магазине для материала: ссылка, размер упаковки и цена с сайта.
 *
 * @property int $id
 * @property int $material_id
 * @property MaterialStore $store
 * @property string $url
 * @property int $pack_milli сколько единиц материала в упаковке, ×1000
 * @property int|null $price_kopecks цена упаковки с сайта
 * @property Carbon|null $priced_at когда цена взята с сайта
 * @property Carbon|null $checked_at последняя попытка
 * @property string|null $error ошибка последней попытки
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Material $material
 */
#[Fillable(['material_id', 'store', 'url', 'pack_milli', 'price_kopecks', 'priced_at', 'checked_at', 'error'])]
class MaterialOffer extends Model
{
    /** @use HasFactory<MaterialOfferFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'store' => MaterialStore::class,
            'pack_milli' => 'integer',
            'price_kopecks' => 'integer',
            'priced_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Material, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** Цена за единицу материала, копейки (округление до копейки); null — цены нет. */
    public function unitPriceKopecks(): ?int
    {
        if ($this->price_kopecks === null || $this->pack_milli <= 0) {
            return null;
        }

        return intdiv($this->price_kopecks * 1000 * 2 + $this->pack_milli, $this->pack_milli * 2);
    }
}
