<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\DesignDocument;
use Illuminate\Foundation\Http\FormRequest;

/** Этаж из страницы загруженного PDF: номер страницы и название этажа. */
class DesignDocumentFloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->designDocument()->project) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['required', 'integer', 'min:1', 'max:'.$this->designDocument()->pages],
            'name' => ['required', 'string', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'page.*' => 'Такой страницы в файле нет.',
            'name.required' => 'Напишите, какой это этаж.',
            'name.max' => 'Название этажа — до 100 символов.',
        ];
    }

    public function page(): int
    {
        return (int) $this->validated('page');
    }

    public function floorName(): string
    {
        return trim((string) $this->validated('name'));
    }

    public function designDocument(): DesignDocument
    {
        $document = $this->route('document');
        abort_unless($document instanceof DesignDocument, 404);

        return $document;
    }
}
