<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Компания-победитель закупки.
 *
 * @property int $id
 * @property string $inn
 * @property string|null $kpp
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $director_name
 * @property string|null $city
 * @property string|null $site_url сайт, где искали контакты (из ЕИС или по домену почты)
 * @property string|null $vk_url
 * @property string|null $telegram_url
 * @property string|null $whatsapp_phone 7XXXXXXXXXX
 * @property string|null $site_phone
 * @property string|null $form_url страница сайта с формой заявки
 * @property Carbon|null $contacts_checked_at
 * @property string|null $contacts_error
 */
#[Fillable(['inn', 'kpp', 'name', 'email', 'phone', 'website', 'director_name', 'city'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contacts_checked_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }
}
