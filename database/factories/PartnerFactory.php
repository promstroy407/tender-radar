<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PartnerKind;
use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * По умолчанию — новая дизайн-студия, которой ещё не писали.
 *
 * @extends Factory<Partner>
 */
class PartnerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Студия «'.fake('ru_RU')->unique()->lastName().'»',
            'kind' => PartnerKind::Designer,
            'status' => PartnerStatus::New,
            'city' => 'Йошкар-Ола',
            'region' => 'Марий Эл',
            'channel' => 'ВК',
            'email' => fake()->safeEmail(),
            'vk' => 'https://vk.ru/demo'.fake()->unique()->numberBetween(1, 999_999),
            'whatsapp' => 'https://wa.me/79'.fake()->numerify('#########'),
            'phone' => '+79'.fake()->numerify('#########'),
            'source_url' => 'https://2gis.ru/yoshkarola/firm/'.fake()->unique()->numerify('##############'),
        ];
    }

    public function status(PartnerStatus $status): static
    {
        return $this->state(fn (): array => [
            'status' => $status,
            'contacted_at' => $status->isContacted() ? now() : null,
        ]);
    }
}
