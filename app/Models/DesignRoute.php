<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Трасса группы на этаже, проведённая вручную.
 *
 * @property int $id
 * @property int $design_floor_id
 * @property int $group_no
 * @property list<array{0: int, 1: int}> $points
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DesignFloor $floor
 */
#[Fillable(['design_floor_id', 'group_no', 'points'])]
class DesignRoute extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['group_no' => 'integer', 'points' => 'array'];
    }

    /**
     * @return BelongsTo<DesignFloor, $this>
     */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(DesignFloor::class, 'design_floor_id');
    }
}
