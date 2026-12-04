<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MountingMethod;
use App\Enums\ObjectType;
use App\Enums\StoveType;
use App\Enums\SupplyPhases;
use App\Models\DesignProject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DesignProject>
 */
class DesignProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Дом '.fake()->lastName(),
            'customer' => fake()->name(),
            'object_type' => ObjectType::House,
            'mounting' => MountingMethod::NewBuild,
            'stove' => StoveType::Gas,
            'phases' => SupplyPhases::Single,
            'allowed_power_w' => 15_000,
            'low_current' => false,
        ];
    }
}
