<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeviceKind;
use Database\Factories\DesignDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Устройство на плане этажа: что стоит, где (пиксели картинки) и в какой группе.
 *
 * @property int $id
 * @property int $design_floor_id
 * @property DeviceKind $kind
 * @property int $x
 * @property int $y
 * @property int|null $group_no
 * @property int|null $key_no  клавиша двухклавишного выключателя у светильника: 1 — «а», 2 — «б»
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DesignFloor $floor
 */
#[Fillable(['design_floor_id', 'kind', 'x', 'y', 'group_no', 'key_no'])]
class DesignDevice extends Model
{
    /** @use HasFactory<DesignDeviceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DeviceKind::class,
            'x' => 'integer',
            'y' => 'integer',
            'group_no' => 'integer',
            'key_no' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<DesignFloor, $this>
     */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(DesignFloor::class, 'design_floor_id');
    }
}
