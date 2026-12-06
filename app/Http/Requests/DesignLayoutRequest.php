<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\DeviceKind;
use App\Enums\RoomKind;
use App\Models\DesignFloor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Сохранение редактора этажа: весь список устройств, комнат и нарисованных трасс (заменяет прежний).
 */
class DesignLayoutRequest extends FormRequest
{
    /** Больше устройств на одном этаже не бывает — защита от мусора. */
    public const MAX_DEVICES = 2000;

    public const MAX_ROOMS = 100;

    /** Линий в одной группе и точек в линии — с запасом, защита от мусора. */
    public const MAX_LINES = 50;

    public const MAX_POINTS = 500;

    public function authorize(): bool
    {
        $floor = $this->floor();

        return $this->user()?->can('update', $floor->project) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $floor = $this->floor();

        return [
            'devices' => ['present', 'array', 'max:'.self::MAX_DEVICES],
            'devices.*.kind' => ['required', Rule::enum(DeviceKind::class)],
            'devices.*.x' => ['required', 'integer', 'min:0', 'max:'.$floor->image_width],
            'devices.*.y' => ['required', 'integer', 'min:0', 'max:'.$floor->image_height],
            'devices.*.group' => ['nullable', 'integer', 'min:1', 'max:99'],
            'devices.*.key' => ['nullable', 'integer', 'in:1,2'],
            'routes' => ['sometimes', 'array', 'max:99'],
            'routes.*.group' => ['required', 'integer', 'min:1', 'max:99', 'distinct'],
            'routes.*.lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'routes.*.lines.*' => ['required', 'array', 'min:2', 'max:'.self::MAX_POINTS],
            'routes.*.lines.*.*' => ['required', 'array', 'size:2'],
            'routes.*.lines.*.*.0' => ['required', 'integer', 'min:0', 'max:'.$floor->image_width],
            'routes.*.lines.*.*.1' => ['required', 'integer', 'min:0', 'max:'.$floor->image_height],
            'rooms' => ['sometimes', 'array', 'max:'.self::MAX_ROOMS],
            'rooms.*.kind' => ['required', Rule::enum(RoomKind::class)],
            'rooms.*.x' => ['required', 'integer', 'min:0', 'max:'.$floor->image_width],
            'rooms.*.y' => ['required', 'integer', 'min:0', 'max:'.$floor->image_height],
            'rooms.*.w' => ['required', 'integer', 'min:5', 'max:'.$floor->image_width],
            'rooms.*.h' => ['required', 'integer', 'min:5', 'max:'.$floor->image_height],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'devices.max' => 'На этаже больше '.self::MAX_DEVICES.' устройств — так не бывает, проверьте план.',
        ];
    }

    public function floor(): DesignFloor
    {
        $floor = $this->route('floor');
        abort_unless($floor instanceof DesignFloor, 404);

        return $floor;
    }

    /**
     * @return list<array{kind: DeviceKind, x: int, y: int, group: int|null, key: int|null}>
     */
    public function devices(): array
    {
        /** @var list<array{kind: string, x: int|string, y: int|string, group?: int|string|null, key?: int|string|null}> $rows */
        $rows = $this->validated('devices');
        $devices = [];
        foreach ($rows as $row) {
            $group = $row['group'] ?? null;
            $key = $row['key'] ?? null;
            $devices[] = [
                'kind' => DeviceKind::from($row['kind']),
                'x' => (int) $row['x'],
                'y' => (int) $row['y'],
                'group' => $group === null ? null : (int) $group,
                'key' => $key === null ? null : (int) $key,
            ];
        }

        return $devices;
    }

    /**
     * Комнаты; не прислали — null, прежние комнаты остаются.
     *
     * @return list<array{kind: RoomKind, x: int, y: int, w: int, h: int}>|null
     */
    public function rooms(): ?array
    {
        if (! $this->has('rooms')) {
            return null;
        }
        /** @var list<array{kind: string, x: int|string, y: int|string, w: int|string, h: int|string}> $rows */
        $rows = $this->validated('rooms', []);
        $rooms = [];
        foreach ($rows as $row) {
            $rooms[] = ['kind' => RoomKind::from($row['kind']), 'x' => (int) $row['x'], 'y' => (int) $row['y'], 'w' => (int) $row['w'], 'h' => (int) $row['h']];
        }

        return $rooms;
    }

    /**
     * Нарисованные трассы; не прислали — null, прежние остаются.
     *
     * @return list<array{group: int, lines: list<list<array{0: int, 1: int}>>}>|null
     */
    public function routes(): ?array
    {
        if (! $this->has('routes')) {
            return null;
        }
        /** @var list<array{group: int|string, lines: list<list<array{0: int|string, 1: int|string}>>}> $rows */
        $rows = $this->validated('routes', []);
        $routes = [];
        foreach ($rows as $row) {
            $lines = [];
            foreach ($row['lines'] as $line) {
                $lines[] = array_map(fn (array $p): array => [(int) $p[0], (int) $p[1]], $line);
            }
            $routes[] = ['group' => (int) $row['group'], 'lines' => $lines];
        }

        return $routes;
    }
}
