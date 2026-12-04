<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DeviceKind;
use App\Models\DesignDevice;
use App\Models\DesignFloor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DesignDevice>
 */
class DesignDeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'design_floor_id' => DesignFloor::factory(),
            'kind' => DeviceKind::Socket,
            'x' => fake()->numberBetween(0, 1000),
            'y' => fake()->numberBetween(0, 800),
            'group_no' => null,
        ];
    }
}
