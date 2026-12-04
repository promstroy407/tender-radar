<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Сообщение владельцу: текст и (или) файл; send_at — когда отправить (пусто — сразу).
 * Доступ проверяет AuthenticateApiToken (OWNER_MESSAGES_TOKEN).
 * Файл — до 45 МБ: бот Telegram принимает до 50 МБ.
 */
class OwnerMessageRequest extends FormRequest
{
    public const FILE_MAX_KB = 46080;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'text' => ['nullable', 'string', 'max:4000', 'required_without:file'],
            'file' => ['nullable', 'file', 'max:'.self::FILE_MAX_KB],
            'file_name' => ['nullable', 'string', 'max:255', 'regex:/^[^\\\\\/:*?"<>|]+$/u'],
            'send_at' => ['nullable', 'date', 'after:-10 minutes', 'before:+2 years'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'text.required_without' => 'Нужен текст или файл.',
            'send_at.after' => 'Время отправки уже прошло.',
            'send_at.before' => 'Напоминание — не дальше чем на 2 года вперёд.',
        ];
    }

    public function sendAt(): ?Carbon
    {
        $value = $this->validated('send_at');

        return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
    }

    public function text(): ?string
    {
        $value = $this->validated('text');

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    public function fileName(): ?string
    {
        $value = $this->validated('file_name');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
