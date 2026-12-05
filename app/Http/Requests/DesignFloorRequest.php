<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\DesignProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Новый этаж картинкой: название и план — картинка или одностраничный PDF (берётся первая страница). */
class DesignFloorRequest extends FormRequest
{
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
        return [
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'plan' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,webp', 'max:30720'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'plan.required' => 'Выберите файл плана: PDF или картинку.',
            'plan.mimes' => 'План — PDF, PNG, JPG или WEBP.',
            'plan.max' => 'Файл больше 30 МБ — сохраните план поменьше.',
        ];
    }

    public function floorName(): string
    {
        return trim((string) $this->validated('name'));
    }

    public function plan(): UploadedFile
    {
        $file = $this->file('plan');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }
}
