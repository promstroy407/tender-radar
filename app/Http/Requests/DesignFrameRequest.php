<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\DesignFloor;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Рамка вокруг дома на плане (пиксели картинки) и размеры дома, мм.
 * У чертежа PDF размеры не вписываются — их даёт масштаб чертежа.
 */
class DesignFrameRequest extends FormRequest
{
    use ValidatesHouseSize;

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
        $maxW = max(20, $floor->image_width - (int) $this->input('x'));
        $maxH = max(20, $floor->image_height - (int) $this->input('y'));

        return [
            'x' => ['required', 'integer', 'min:0', 'max:'.$floor->image_width],
            'y' => ['required', 'integer', 'min:0', 'max:'.$floor->image_height],
            'w' => ['required', 'integer', 'min:20', 'max:'.$maxW],
            'h' => ['required', 'integer', 'min:20', 'max:'.$maxH],
        ] + ($floor->hasDrawingScale() ? [] : $this->houseSizeRules());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'w.min' => 'Рамка слишком маленькая — обведите дом целиком.',
            'h.min' => 'Рамка слишком маленькая — обведите дом целиком.',
            'w.max' => 'Рамка выходит за край плана.',
            'h.max' => 'Рамка выходит за край плана.',
        ] + $this->houseSizeMessages();
    }

    public function floor(): DesignFloor
    {
        $floor = $this->route('floor');
        abort_unless($floor instanceof DesignFloor, 404);

        return $floor;
    }

    /** Длина дома, если её надо было вписать (план без масштаба). */
    public function optionalLengthMm(): ?int
    {
        return $this->floor()->hasDrawingScale() ? null : $this->lengthMm();
    }

    public function optionalWidthMm(): ?int
    {
        return $this->floor()->hasDrawingScale() ? null : $this->widthMm();
    }

    /** @return array{x: int, y: int, w: int, h: int} */
    public function frame(): array
    {
        return [
            'x' => (int) $this->validated('x'),
            'y' => (int) $this->validated('y'),
            'w' => (int) $this->validated('w'),
            'h' => (int) $this->validated('h'),
        ];
    }
}
