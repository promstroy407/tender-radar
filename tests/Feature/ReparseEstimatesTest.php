<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EstimateFileStatus;
use App\Enums\LineMatch;
use App\Jobs\ParseEstimateFile;
use App\Models\EstimateFile;
use App\Models\EstimateLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReparseEstimatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_files_without_manual_work_are_reparsed(): void
    {
        $auto = EstimateFile::factory()->create();
        EstimateLine::factory()->create(['estimate_file_id' => $auto->id, 'estimate_id' => $auto->estimate_id]);

        $manual = EstimateFile::factory()->create();
        EstimateLine::factory()->create(['estimate_file_id' => $manual->id, 'estimate_id' => $manual->estimate_id, 'match' => LineMatch::Manual]);

        EstimateFile::factory()->create(['status' => EstimateFileStatus::Failed]);

        Queue::fake();
        $this->artisan('estimates:reparse')->assertSuccessful();

        Queue::assertPushed(ParseEstimateFile::class, 1);
        Queue::assertPushed(ParseEstimateFile::class, fn (ParseEstimateFile $job): bool => $job->file->is($auto));
    }
}
