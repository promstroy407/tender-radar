<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DesignFloor;
use App\Models\DesignProject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DesignFloor>
 */
class DesignFloorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'design_project_id' => DesignProject::factory(),
            'name' => '1 этаж',
            'position' => 1,
            'image_path' => 'design/test/plan.png',
            'image_width' => 1000,
            'image_height' => 800,
        ];
    }
}
