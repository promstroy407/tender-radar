<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\OwnerMessages\OwnerMessageRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Сообщение владельцу: текст и (или) файл; send_at — когда отправить (пусто — сразу).
 * Доступ проверяет AuthenticateApiToken (OWNER_MESSAGES_TOKEN).
 */
class OwnerMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(OwnerMessageRules $rules): array
    {
        return $rules->rules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return (new OwnerMessageRules)->messages();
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
