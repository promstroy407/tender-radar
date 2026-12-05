<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DesignDocument;
use App\Models\DesignProject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DesignDocument>
 */
class DesignDocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'design_project_id' => DesignProject::factory(),
            'name' => 'Проект дома.pdf',
            'path' => 'design/test/docs/'.fake()->uuid().'.pdf',
            'pages' => 3,
        ];
    }
}
