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
 * Этаж проекта: картинка плана, рамка вокруг дома с его размерами и расставленное оборудование.
 *
 * @property int $id
 * @property int $design_project_id
 * @property string $name
 * @property int $position
 * @property string $image_path
 * @property int $image_width
 * @property int $image_height
 * @property int|null $frame_x рамка по наружным стенам дома, пиксели картинки
 * @property int|null $frame_y
 * @property int|null $frame_w
 * @property int|null $frame_h
 * @property int|null $length_mm длина дома по горизонтали плана
 * @property int|null $width_mm ширина дома по вертикали плана
 * @property int|null $drawing_scale знаменатель масштаба чертежа PDF (100 = 1:100)
 * @property int|null $image_dpi разрешение, с которым страница PDF стала картинкой
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DesignProject $project
 * @property-read Collection<int, DesignDevice> $devices
 * @property-read Collection<int, DesignRoom> $rooms
 * @property-read Collection<int, DesignRoute> $routes
 */
#[Fillable(['design_project_id', 'name', 'position', 'image_path', 'image_width', 'image_height', 'frame_x', 'frame_y', 'frame_w', 'frame_h', 'length_mm', 'width_mm', 'drawing_scale', 'image_dpi'])]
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
            'frame_x' => 'integer',
            'frame_y' => 'integer',
            'frame_w' => 'integer',
            'frame_h' => 'integer',
            'length_mm' => 'integer',
            'width_mm' => 'integer',
            'drawing_scale' => 'integer',
            'image_dpi' => 'integer',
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
        return $this->hasMany(DesignDevice::class);
    }

    /**
     * @return HasMany<DesignRoom, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(DesignRoom::class)->orderBy('id');
    }

    /**
     * Трассы групп, проведённые вручную.
     *
     * @return HasMany<DesignRoute, $this>
     */
    public function routes(): HasMany
    {
        return $this->hasMany(DesignRoute::class);
    }

    /** Этаж со страницы PDF: масштаб известен из чертежа, вписывать размеры не нужно. */
    public function hasDrawingScale(): bool
    {
        return $this->drawing_scale !== null && $this->drawing_scale > 0 && $this->image_dpi !== null && $this->image_dpi > 0;
    }

    /** Можно считать метры: масштаб чертежа известен или дом обведён рамкой с размерами. */
    public function hasScale(): bool
    {
        return $this->hasDrawingScale()
            || ($this->frame_w !== null && $this->frame_w > 0 && $this->length_mm !== null && $this->length_mm > 0);
    }

    /**
     * Миллиметров в одном пикселе плана: по масштабу чертежа (1 дюйм = 25,4 мм бумаги)
     * или из длины дома и ширины рамки; без того и другого — null.
     */
    public function mmPerPixel(): ?float
    {
        if ($this->hasDrawingScale()) {
            return (int) $this->drawing_scale * 25.4 / (int) $this->image_dpi;
        }

        return $this->hasScale() ? (int) $this->length_mm / (int) $this->frame_w : null;
    }
}
