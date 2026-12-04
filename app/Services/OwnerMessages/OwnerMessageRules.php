<?php

declare(strict_types=1);

namespace App\Services\OwnerMessages;

/**
 * Правила полей сообщения владельцу — общие для API и «почтового ящика» в ветке soobshcheniya.
 */
class OwnerMessageRules
{
    /** Бот Telegram принимает файлы до 50 МБ — берём 45 с запасом. */
    public const FILE_MAX_KB = 46080;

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
}
