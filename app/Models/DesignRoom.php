<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RoomKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Комната на плане этажа (пиксели картинки плана).
 *
 * @property int $id
 * @property int $design_floor_id
 * @property RoomKind $kind
 * @property int $x
 * @property int $y
 * @property int $w
 * @property int $h
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DesignFloor $floor
 */
#[Fillable(['design_floor_id', 'kind', 'x', 'y', 'w', 'h'])]
class DesignRoom extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => RoomKind::class, 'x' => 'integer', 'y' => 'integer', 'w' => 'integer', 'h' => 'integer'];
    }

    /**
     * @return BelongsTo<DesignFloor, $this>
     */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(DesignFloor::class, 'design_floor_id');
    }

    public function contains(int $x, int $y): bool
    {
        return $x >= $this->x && $x <= $this->x + $this->w && $y >= $this->y && $y <= $this->y + $this->h;
    }
}
