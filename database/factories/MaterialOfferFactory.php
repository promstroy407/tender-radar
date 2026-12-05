<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MaterialStore;
use App\Models\Material;
use App\Models\MaterialOffer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaterialOffer>
 */
class MaterialOfferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'material_id' => Material::factory(),
            'store' => MaterialStore::Lemana,
            'url' => 'https://lemanapro.ru/product/kabel-'.fake()->unique()->numberBetween(1, 1_000_000).'/',
            'pack_milli' => 1000,
            'price_kopecks' => null,
        ];
    }
}
