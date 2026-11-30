<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;

/** Параметры пробного запроса к ЕИС — чтобы настроить сбор новых типов документов. */
class EisProbeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Setting::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'region' => ['nullable', 'regex:/^\d{2}$/'],
            'law' => ['nullable', 'in:44,223'],
            'subsystem' => ['nullable', 'regex:/^[A-Z0-9]{2,12}$/'],
            'document_type' => ['nullable', 'regex:/^[A-Za-z0-9]{2,60}$/'],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /**
     * @return array{string, string, string|null, string, string|null}
     */
    public function probeParameters(): array
    {
        $value = function (string $field): ?string {
            $raw = $this->validated($field);

            return is_string($raw) && $raw !== '' ? $raw : null;
        };

        return [
            $value('region') ?? '12',
            $value('subsystem') ?? 'RGK',
            $value('document_type'),
            $value('law') ?? '44',
            $value('date'),
        ];
    }
}
