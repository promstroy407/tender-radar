<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Material;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Material>
 */
class MaterialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'test-'.fake()->unique()->numberBetween(1, 1_000_000),
            'name' => 'Кабель ВВГнг(А)-LS 3×2,5',
            'unit' => 'м',
            'manual_price_kopecks' => null,
        ];
    }
}
