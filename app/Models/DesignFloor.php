<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DesignFloorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Этаж проекта: картинка плана, масштаб и расставленное оборудование.
 *
 * @property int $id
 * @property int $design_project_id
 * @property string $name
 * @property int $position
 * @property string $image_path
 * @property int $image_width
 * @property int $image_height
 * @property int|null $scale_px
 * @property int|null $scale_mm
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DesignProject $project
 * @property-read Collection<int, DesignDevice> $devices
 */
#[Fillable(['design_project_id', 'name', 'position', 'image_path', 'image_width', 'image_height', 'scale_px', 'scale_mm'])]
class DesignFloor extends Model
{
    /** @use HasFactory<DesignFloorFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'image_width' => 'integer',
            'image_height' => 'integer',
            'scale_px' => 'integer',
            'scale_mm' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<DesignProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(DesignProject::class, 'design_project_id');
    }

    /**
     * @return HasMany<DesignDevice, $this>
     */
    public function devices(): HasMany
    {
        // По порядку расстановки: от него зависят номера автоматических групп в расчёте.
        return $this->hasMany(DesignDevice::class)->orderBy('id');
    }

    public function hasScale(): bool
    {
        return $this->scale_px !== null && $this->scale_mm !== null && $this->scale_px > 0;
    }

    /** Миллиметров в одном пикселе плана; без масштаба — null. */
    public function mmPerPixel(): ?float
    {
        return $this->hasScale() ? (int) $this->scale_mm / (int) $this->scale_px : null;
    }
}
