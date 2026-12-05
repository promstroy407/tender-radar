<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\DeviceKind;
use App\Models\DesignFloor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Сохранение редактора этажа: масштаб и весь список устройств (заменяет прежний).
 */
class DesignLayoutRequest extends FormRequest
{
    /** Больше устройств на одном этаже не бывает — защита от мусора. */
    public const MAX_DEVICES = 2000;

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
     * @return list<array{kind: DeviceKind, x: int, y: int, group: int|null}>
     */
    public function devices(): array
    {
        /** @var list<array{kind: string, x: int|string, y: int|string, group?: int|string|null}> $rows */
        $rows = $this->validated('devices');
        $devices = [];
        foreach ($rows as $row) {
            $group = $row['group'] ?? null;
            $devices[] = [
                'kind' => DeviceKind::from($row['kind']),
                'x' => (int) $row['x'],
                'y' => (int) $row['y'],
                'group' => $group === null ? null : (int) $group,
            ];
        }

        return $devices;
    }
}
