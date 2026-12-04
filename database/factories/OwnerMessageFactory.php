<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\OwnerMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OwnerMessage>
 */
class OwnerMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'text' => 'Напоминание: '.fake()->sentence(),
            'file_path' => null,
            'file_name' => null,
            'send_at' => now()->addHour(),
        ];
    }

    public function due(): static
    {
        return $this->state(fn (): array => ['send_at' => now()->subMinute()]);
    }
}
