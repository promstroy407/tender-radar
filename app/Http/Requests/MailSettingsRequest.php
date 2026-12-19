<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;

class MailSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Setting::class) ?? false;
    }

    /** Пароль копируют с пробелами между группами букв — пробелы не часть пароля. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('password'))) {
            $this->merge(['password' => preg_replace('/\s+/u', '', $this->input('password'))]);
        }
    }

    /**
     * Пустой пароль — оставить прежний; флажок «удалить» — стереть.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'address' => ['required', 'string', 'max:255', 'email:rfc', 'regex:/@(yandex\.ru|ya\.ru|es12\.ru)$/i'],
            'password' => ['nullable', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9]+$/'],
            'clear_password' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'address.regex' => 'Нужен ящик Яндекса: …@yandex.ru, …@ya.ru или …@es12.ru (Яндекс 360).',
            'password.regex' => 'Пароль приложения Яндекса — латинские буквы и цифры, без пробелов.',
        ];
    }

    public function address(): string
    {
        return mb_strtolower(trim($this->string('address')->toString()));
    }

    public function password(): ?string
    {
        $value = $this->string('password')->toString();

        return $value === '' ? null : $value;
    }
}
