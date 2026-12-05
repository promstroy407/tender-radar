<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\DesignFloor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Масштаб чертежа PDF, если лист не 1:100. */
class DesignDrawingScaleRequest extends FormRequest
{
    public const SCALES = [25, 50, 75, 100, 200];

    public function authorize(): bool
    {
        $floor = $this->route('floor');

        return $floor instanceof DesignFloor && ($this->user()?->can('update', $floor->project) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['drawing_scale' => ['required', 'integer', Rule::in(self::SCALES)]];
    }

    public function drawingScale(): int
    {
        return (int) $this->validated('drawing_scale');
    }
}
