<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\DesignProject;
use Illuminate\Foundation\Http\FormRequest;

/** Этаж без плана: название и размеры дома, мм. */
class DesignBlankFloorRequest extends FormRequest
{
    use ValidatesHouseSize;

    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof DesignProject && ($this->user()?->can('update', $project) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:100']] + $this->houseSizeRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->houseSizeMessages();
    }

    public function floorName(): string
    {
        return trim((string) $this->validated('name'));
    }
}
