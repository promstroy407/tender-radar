<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\DesignProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** PDF проекта целиком — дальше выбираются страницы с планами этажей. */
class DesignDocumentRequest extends FormRequest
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
            'document' => ['required', 'file', 'mimes:pdf', 'max:51200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document.required' => 'Выберите PDF с проектом.',
            'document.mimes' => 'Сюда — только PDF. Отдельный план картинкой загрузите ниже.',
            'document.max' => 'Файл больше 50 МБ — сохраните PDF поменьше.',
        ];
    }

    public function document(): UploadedFile
    {
        $file = $this->file('document');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }
}
