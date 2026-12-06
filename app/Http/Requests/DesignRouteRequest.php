<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\DesignFloor;
use Illuminate\Foundation\Http\FormRequest;

/** Трасса группы, проведённая вручную: точки ломаной в пикселях плана. */
class DesignRouteRequest extends FormRequest
{
    public const MAX_POINTS = 500;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->floor()->project) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $floor = $this->floor();

        return [
            'points' => ['required', 'array', 'min:2', 'max:'.self::MAX_POINTS],
            'points.*' => ['required', 'array', 'size:2'],
            'points.*.0' => ['required', 'integer', 'min:0', 'max:'.$floor->image_width],
            'points.*.1' => ['required', 'integer', 'min:0', 'max:'.$floor->image_height],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['points.min' => 'В трассе нужно хотя бы две точки.'];
    }

    public function floor(): DesignFloor
    {
        $floor = $this->route('floor');
        abort_unless($floor instanceof DesignFloor, 404);

        return $floor;
    }

    /** @return list<array{0: int, 1: int}> */
    public function points(): array
    {
        /** @var list<array{0: int|string, 1: int|string}> $rows */
        $rows = $this->validated('points');

        return array_values(array_map(fn (array $p): array => [(int) $p[0], (int) $p[1]], $rows));
    }
}
