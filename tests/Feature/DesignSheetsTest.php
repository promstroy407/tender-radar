<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DesignProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsDesignHouse;
use Tests\TestCase;

/** Этап 4 раздела «Проект»: листы проекта ЭОМ в PDF. */
class DesignSheetsTest extends TestCase
{
    use BuildsDesignHouse;
    use RefreshDatabase;

    public function test_project_sheets_are_downloaded_as_pdf(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $project = $this->houseWithLayout();
        $floor = $project->floors()->firstOrFail();
        $image = imagecreatetruecolor(600, 500);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        ob_start();
        imagepng($image);
        Storage::disk('local')->put($floor->image_path, (string) ob_get_clean());

        $this->actingAs($admin)->get('/design/'.$project->id)->assertOk()->assertSee('Скачать проект PDF');
        $response = $this->actingAs($admin)->get('/design/'.$project->id.'/sheets.pdf');

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment;', (string) $response->headers->get('Content-Disposition'));
        $pdf = (string) $response->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        // Общие данные, расчёт, схема, один план, спецификация.
        $this->assertMatchesRegularExpression('#/Type /Pages.*?/Count 5#s', $pdf);

        if (getenv('SAVE_SHEETS_SAMPLE')) {
            file_put_contents((string) getenv('SAVE_SHEETS_SAMPLE'), $pdf);
        }
    }

    public function test_sheets_need_panel_and_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();

        $this->actingAs($admin)->get('/design/'.$project->id.'/sheets.pdf')
            ->assertRedirect('/design/'.$project->id.'#raschet')
            ->assertSessionHasErrors('calculation');
        $this->actingAs(User::factory()->create())->get('/design/'.$project->id.'/sheets.pdf')->assertForbidden();
    }
}
