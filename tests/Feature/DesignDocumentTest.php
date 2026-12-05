<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DesignDocument;
use App\Models\DesignFloor;
use App\Models\DesignProject;
use App\Models\User;
use App\Services\Design\PlanImageConverter;
use App\Services\Design\PlanImageException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

/** PDF проекта целиком (владелец 05.12): загрузили файл — выбрали страницу — получили этаж. */
class DesignDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_pdf_is_uploaded_once_and_all_pages_are_shown(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();
        $this->mock(PlanImageConverter::class, function (MockInterface $mock): void {
            $mock->shouldReceive('thumbnails')->once()->andReturn([$this->png(60, 40), $this->png(60, 40), $this->png(60, 40)]);
        });

        $response = $this->actingAs($admin)->post('/design/'.$project->id.'/documents', [
            'document' => UploadedFile::fake()->create('Проект дома.pdf', 500, 'application/pdf'),
        ]);

        $document = DesignDocument::query()->sole();
        $response->assertRedirect('/design/'.$project->id.'#doc-'.$document->id);
        $this->assertSame('Проект дома.pdf', $document->name);
        $this->assertSame(3, $document->pages);
        Storage::disk('local')->assertExists($document->path);
        Storage::disk('local')->assertExists($document->thumbnailPath(3));

        $this->actingAs($admin)->get('/design/'.$project->id)
            ->assertOk()
            ->assertSee('Проект дома.pdf · страниц: 3')
            ->assertSee('Страница 3')
            ->assertSee('Сделать этажом');
        $this->actingAs($admin)->get('/design-documents/'.$document->id.'/pages/2')->assertOk();
        $this->actingAs($admin)->get('/design-documents/'.$document->id.'/pages/4')->assertNotFound();
    }

    public function test_floor_is_made_from_chosen_page(): void
    {
        $admin = User::factory()->admin()->create();
        $document = DesignDocument::factory()->create(['pages' => 25]);
        Storage::disk('local')->put($document->path, '%PDF-1.4');
        $this->mock(PlanImageConverter::class, function (MockInterface $mock): void {
            $mock->shouldReceive('prepare')->once()
                ->withArgs(fn (string $path, string $ext, int $page): bool => str_ends_with($path, '.pdf') && $ext === 'pdf' && $page === 12)
                ->andReturn(['path' => $this->png(1200, 800), 'extension' => 'png', 'width' => 1200, 'height' => 800]);
            $mock->shouldReceive('pdfDpi')->andReturn(200);
        });

        $response = $this->actingAs($admin)->post('/design-documents/'.$document->id.'/floors', ['page' => '12', 'name' => '1 этаж']);

        $floor = DesignFloor::query()->sole();
        $response->assertRedirect('/design-floors/'.$floor->id);
        $this->assertSame($document->design_project_id, $floor->design_project_id);
        $this->assertSame('1 этаж', $floor->name);
        $this->assertSame(1200, $floor->image_width);
        Storage::disk('local')->assertExists($floor->image_path);
        // Размеры вписывать не нужно: чертёж 1:100, 200 dpi — 12,7 мм в пикселе.
        $this->assertTrue($floor->hasScale());
        $this->assertSame(12.7, $floor->mmPerPixel());
    }

    public function test_page_must_exist_in_file(): void
    {
        $admin = User::factory()->admin()->create();
        $document = DesignDocument::factory()->create(['pages' => 3]);

        $this->actingAs($admin)->post('/design-documents/'.$document->id.'/floors', ['page' => '4', 'name' => '1 этаж'])
            ->assertSessionHasErrors('page');
        $this->actingAs($admin)->post('/design-documents/'.$document->id.'/floors', ['page' => '2', 'name' => ''])
            ->assertSessionHasErrors('name');
        $this->assertSame(0, DesignFloor::query()->count());
    }

    public function test_only_pdf_and_broken_pdf_gives_clear_message(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();
        // Подмена до первого запроса: контроллер маршрута создаётся один раз и запоминается.
        $this->mock(PlanImageConverter::class, function (MockInterface $mock): void {
            $mock->shouldReceive('thumbnails')->once()->andThrow(new PlanImageException('PDF не открылся.'));
        });

        $this->actingAs($admin)->post('/design/'.$project->id.'/documents', [
            'document' => UploadedFile::fake()->image('plan.png'),
        ])->assertSessionHasErrors('document');
        $this->actingAs($admin)->post('/design/'.$project->id.'/documents', [
            'document' => UploadedFile::fake()->create('broken.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('document');

        $this->assertSame(0, DesignDocument::query()->count());
    }

    public function test_deleting_file_keeps_floors(): void
    {
        $admin = User::factory()->admin()->create();
        $document = DesignDocument::factory()->create();
        Storage::disk('local')->put($document->path, '%PDF-1.4');
        Storage::disk('local')->put($document->thumbnailPath(1), 'png');
        $floor = DesignFloor::factory()->create(['design_project_id' => $document->design_project_id]);

        $this->actingAs($admin)->delete('/design-documents/'.$document->id)->assertRedirect('/design/'.$document->design_project_id);

        $this->assertSame(0, DesignDocument::query()->count());
        Storage::disk('local')->assertMissing($document->path);
        Storage::disk('local')->assertMissing($document->thumbnailPath(1));
        $this->assertTrue($floor->fresh() !== null);
    }

    public function test_only_admins_upload_and_use_files(): void
    {
        $user = User::factory()->create();
        $document = DesignDocument::factory()->create();

        $this->actingAs($user)->post('/design/'.$document->design_project_id.'/documents', [
            'document' => UploadedFile::fake()->create('p.pdf', 10, 'application/pdf'),
        ])->assertForbidden();
        $this->actingAs($user)->get('/design-documents/'.$document->id.'/pages/1')->assertForbidden();
        $this->actingAs($user)->post('/design-documents/'.$document->id.'/floors', ['page' => '1', 'name' => '1 этаж'])->assertForbidden();
        $this->actingAs($user)->delete('/design-documents/'.$document->id)->assertForbidden();
    }

    /**
     * @param  positive-int  $width
     * @param  positive-int  $height
     */
    private function png(int $width, int $height): string
    {
        $path = tempnam(sys_get_temp_dir(), 'plan').'.png';
        $image = imagecreatetruecolor($width, $height);
        imagepng($image, $path);

        return $path;
    }
}
