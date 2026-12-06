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
 * @property list<array{0: int, 1: int}> $points  первая линия (для старых записей — единственная)
 * @property list<list<array{0: int, 1: int}>>|null $lines  все линии группы на этаже
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DesignFloor $floor
 */
#[Fillable(['design_floor_id', 'group_no', 'points', 'lines'])]
class DesignRoute extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['group_no' => 'integer', 'points' => 'array', 'lines' => 'array'];
    }

    /**
     * Линии трассы: у группы на этаже их может быть несколько (ветки).
     *
     * @return list<list<array{0: int, 1: int}>>
     */
    public function polylines(): array
    {
        $lines = $this->lines ?? [$this->points];
        $result = [];
        foreach ($lines as $line) {
            $points = array_map(fn (array $p): array => [(int) $p[0], (int) $p[1]], $line);
            if (count($points) >= 2) {
                $result[] = $points;
            }
        }

        return $result;
    }

    /**
     * @return BelongsTo<DesignFloor, $this>
     */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(DesignFloor::class, 'design_floor_id');
    }
}
