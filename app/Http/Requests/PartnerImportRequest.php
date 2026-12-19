<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;

/** Загрузка базы партнёров файлом CSV. */
class PartnerImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Partner::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // До 5 МБ: база на 500 фирм весит около 150 КБ.
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Выберите файл CSV.',
            'file.mimes' => 'Нужен файл CSV.',
        ];
    }
}
