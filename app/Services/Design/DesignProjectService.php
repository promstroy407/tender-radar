<?php

declare(strict_types=1);

namespace App\Services\Design;

use App\Enums\DeviceKind;
use App\Models\DesignDocument;
use App\Models\DesignFloor;
use App\Models\DesignProject;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Раздел «Проект»: проекты, этажи с планами и расстановка оборудования.
 */
class DesignProjectService
{
    public function __construct(
        private readonly FilesystemFactory $storage,
        private readonly ConnectionInterface $db,
        private readonly PlanImageConverter $converter,
    ) {}

    /**
     * @param  array<string, mixed>  $data  проверенные поля из DesignProjectRequest
     */
    public function create(array $data, User $user): DesignProject
    {
        return DesignProject::query()->create($data + ['user_id' => $user->id]);
    }

    public function addFloor(DesignProject $project, string $name, UploadedFile $plan): DesignFloor
    {
        $source = (string) $plan->getRealPath();
        $image = $this->converter->prepare($source, (string) $plan->getClientOriginalExtension());

        return $this->storeFloor($project, $name, $image, $source);
    }

    /**
     * PDF проекта целиком: сохраняем файл и миниатюры всех страниц, чтобы выбрать,
     * какая страница — какой этаж.
     */
    public function addDocument(DesignProject $project, UploadedFile $pdf): DesignDocument
    {
        $source = (string) $pdf->getRealPath();
        $thumbnails = $this->converter->thumbnails($source);

        $path = $this->folder($project).'/docs/'.Str::uuid()->toString().'.pdf';
        $this->putFile($path, $source);
        $document = $project->documents()->create([
            'name' => mb_substr((string) $pdf->getClientOriginalName(), 0, 255),
            'path' => $path,
            'pages' => count($thumbnails),
        ]);
        foreach ($thumbnails as $i => $thumbnail) {
            $this->putFile($document->thumbnailPath($i + 1), $thumbnail);
            @unlink($thumbnail);
        }
        @rmdir(dirname($thumbnails[0] ?? ''));

        return $document;
    }

    /** Этаж из выбранной страницы загруженного PDF. */
    public function floorFromDocument(DesignDocument $document, int $page, string $name): DesignFloor
    {
        $image = $this->converter->prepare($this->storage->disk('local')->path($document->path), 'pdf', $page);

        return $this->storeFloor($document->project, $name, $image, null);
    }

    public function thumbnailPath(DesignDocument $document, int $page): string
    {
        return $this->storage->disk('local')->path($document->thumbnailPath($page));
    }

    public function deleteDocument(DesignDocument $document): void
    {
        $disk = $this->storage->disk('local');
        $disk->delete($document->path);
        $disk->deleteDirectory($document->thumbnailsFolder());
        $document->delete();
    }

    /**
     * @param  array{path: string, extension: string, width: int, height: int}  $image
     */
    private function storeFloor(DesignProject $project, string $name, array $image, ?string $source): DesignFloor
    {
        $path = $this->folder($project).'/'.Str::uuid()->toString().'.'.$image['extension'];
        $this->putFile($path, $image['path']);
        if ($image['path'] !== $source) {
            @unlink($image['path']);
        }

        $position = (int) $project->floors()->max('position') + 1;

        return $project->floors()->create([
            'name' => $name,
            'position' => $position,
            'image_path' => $path,
            'image_width' => $image['width'],
            'image_height' => $image['height'],
        ]);
    }

    private function putFile(string $path, string $source): void
    {
        $stream = fopen($source, 'rb');
        if ($stream === false) {
            throw new PlanImageException('Не удалось прочитать файл плана.');
        }
        $this->storage->disk('local')->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
    }

    /**
     * Сохраняет масштаб и заменяет список устройств этажа целиком.
     *
     * @param  list<array{kind: DeviceKind, x: int, y: int, group: int|null}>  $devices
     */
    public function saveLayout(DesignFloor $floor, ?int $scalePx, ?int $scaleMm, array $devices): void
    {
        $this->db->transaction(function () use ($floor, $scalePx, $scaleMm, $devices): void {
            $floor->update(['scale_px' => $scalePx, 'scale_mm' => $scaleMm]);
            $floor->devices()->delete();
            $now = Carbon::now();
            $rows = [];
            foreach ($devices as $device) {
                $rows[] = [
                    'design_floor_id' => $floor->id,
                    'kind' => $device['kind']->value,
                    'x' => $device['x'],
                    'y' => $device['y'],
                    'group_no' => $device['group'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                $floor->devices()->insert($chunk);
            }
        });
    }

    public function deleteFloor(DesignFloor $floor): void
    {
        $this->storage->disk('local')->delete($floor->image_path);
        $floor->delete();
    }

    public function delete(DesignProject $project): void
    {
        $this->storage->disk('local')->deleteDirectory($this->folder($project));
        $project->delete();
    }

    public function imagePath(DesignFloor $floor): string
    {
        return $this->storage->disk('local')->path($floor->image_path);
    }

    /**
     * Сколько устройств каждого вида в проекте — для сводки на странице.
     *
     * @return array<string, int>
     */
    public function deviceCounts(DesignProject $project): array
    {
        $counts = [];
        foreach ($project->floors as $floor) {
            foreach ($floor->devices as $device) {
                $label = $device->kind->label();
                $counts[$label] = ($counts[$label] ?? 0) + 1;
            }
        }
        ksort($counts);

        return $counts;
    }

    private function folder(DesignProject $project): string
    {
        return 'design/'.$project->id;
    }
}
