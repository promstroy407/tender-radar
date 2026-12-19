<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PartnerKind;
use App\Enums\PartnerStatus;
use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Партнёр по увлажнению: фирма, которая рекомендует системы заказчикам за вознаграждение.
 *
 * @property int $id
 * @property string $name
 * @property PartnerKind $kind
 * @property PartnerStatus $status
 * @property string|null $city
 * @property string|null $region
 * @property string|null $channel
 * @property string|null $email
 * @property string|null $site
 * @property string|null $vk
 * @property string|null $whatsapp
 * @property string|null $telegram
 * @property string|null $max
 * @property string|null $phone
 * @property string|null $source_url
 * @property Carbon|null $contacted_at
 * @property Carbon|null $remind_on
 * @property string|null $note
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'name', 'kind', 'status', 'city', 'region', 'channel', 'email', 'site', 'vk', 'whatsapp',
    'telegram', 'max', 'phone', 'source_url', 'contacted_at', 'remind_on', 'note',
])]
class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    /** Первый номер WhatsApp из поля (там может быть несколько ссылок wa.me). */
    public function whatsappPhone(): ?string
    {
        if (preg_match('~wa\.me/(\d{11})~', (string) $this->whatsapp, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /** Первая ссылка из поля с несколькими адресами через пробел. */
    public function firstLink(?string $value): ?string
    {
        $first = explode(' ', trim((string) $value))[0];

        return $first === '' ? null : $first;
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => PartnerKind::class,
            'status' => PartnerStatus::class,
            'contacted_at' => 'datetime',
            'remind_on' => 'date',
        ];
    }
}
