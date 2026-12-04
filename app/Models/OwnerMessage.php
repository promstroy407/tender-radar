<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\OwnerMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Сообщение или напоминание владельцу в Telegram: текст и (или) файл, время отправки.
 *
 * @property int $id
 * @property string|null $text
 * @property string|null $file_path
 * @property string|null $file_name
 * @property Carbon $send_at
 * @property Carbon|null $sent_at
 * @property int $attempts
 * @property string|null $last_error
 * @property string|null $external_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['text', 'file_path', 'file_name', 'send_at', 'external_id'])]
class OwnerMessage extends Model
{
    /** @use HasFactory<OwnerMessageFactory> */
    use HasFactory;

    /** После стольких неудачных попыток сообщение больше не отправляется. */
    public const MAX_ATTEMPTS = 3;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'send_at' => 'datetime',
            'sent_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function isSent(): bool
    {
        return $this->sent_at !== null;
    }

    /**
     * Ещё не отправлены и попытки не исчерпаны.
     *
     * @param  Builder<OwnerMessage>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('sent_at')->where('attempts', '<', self::MAX_ATTEMPTS);
    }
}
