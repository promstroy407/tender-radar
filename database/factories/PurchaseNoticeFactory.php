<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProcurementLaw;
use App\Models\PurchaseNotice;
use App\Models\Region;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseNotice>
 */
class PurchaseNoticeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'law' => ProcurementLaw::Fz44,
            'purchase_number' => fake()->unique()->numerify('03732000#############'),
            'version_number' => 1,
            'region_code' => Region::factory(),
            'placing_way' => 'Электронный аукцион',
            'subject' => 'Поставка системы увлажнения воздуха для учреждения № '.fake()->numberBetween(1, 999),
            'customer_name' => 'ГБУ «'.fake()->company().'»',
            'customer_inn' => fake()->numerify('##########'),
            'max_price_kopecks' => fake()->numberBetween(10_000, 5_000_000) * 100,
            'published_at' => now()->subDays(2),
            'submission_ends_at' => now()->addDays(7),
            'contact_person' => 'Иванова Анна Сергеевна',
            'contact_email' => 'zakupki@example.test',
            'contact_phone' => '+74950000000',
            'delivery_place' => 'г. Москва, ул. Примерная, д. 1',
        ];
    }

    /** Срок подачи заявок уже прошёл. */
    public function closed(int $daysAgo = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'published_at' => now()->subDays($daysAgo + 10),
            'submission_ends_at' => now()->subDays($daysAgo),
        ]);
    }
}
