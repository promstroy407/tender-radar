<?php

declare(strict_types=1);

namespace App\Services\Design;

use App\Enums\DeviceKind;
use App\Enums\RoomKind;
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
    /** Масштаб чертежей PDF по умолчанию: планы домов — 1:100. */
    public const int DEFAULT_DRAWING_SCALE = 100;

    public function __construct(
        private readonly FilesystemFactory $storage,
        private readonly ConnectionInterface $db,
        private readonly PlanImageConverter $converter,
        private readonly PlanImageCropper $cropper,
    ) {}

    /**
     * @param  array<string, mixed>  $data  проверенные поля из DesignProjectRequest
     */
    public function create(array $data, User $user): DesignProject
    {
        return DesignProject::query()->create($data + ['user_id' => $user->id]);
    }

    /** Этаж без плана: чистый лист с прямоугольником дома заданных размеров. */
    public function addBlankFloor(DesignProject $project, string $name, int $lengthMm, int $widthMm): DesignFloor
    {
        $blank = $this->cropper->blank($lengthMm, $widthMm);
        $floor = $this->storeFloor($project, $name, ['path' => $blank['path'], 'extension' => 'png', 'width' => $blank['width'], 'height' => $blank['height']], null);
        $floor->update([
            'frame_x' => $blank['frame_x'],
            'frame_y' => $blank['frame_y'],
            'frame_w' => $blank['frame_w'],
            'frame_h' => $blank['frame_h'],
            'length_mm' => $lengthMm,
            'width_mm' => $widthMm,
        ]);

        return $floor;
    }

    /**
     * Рамка вокруг дома: план обрезается по рамке с полем (на листе часто несколько планов),
     * устройства сдвигаются вместе с ним, оказавшиеся за краем — убираются. Размеры дома
     * у чертежа PDF считаются по масштабу; у картинки без масштаба — вписанные.
     *
     * @return int сколько устройств убрано за краем
     */
    public function frameFloor(DesignFloor $floor, int $x, int $y, int $w, int $h, ?int $lengthMm, ?int $widthMm): int
    {
        $mmPerPx = $floor->hasDrawingScale() ? $floor->mmPerPixel() : null;
        if ($mmPerPx !== null) {
            $lengthMm = (int) round($w * $mmPerPx);
            $widthMm = (int) round($h * $mmPerPx);
        }
        if ($lengthMm === null || $widthMm === null) {
            throw new PlanImageException('Впишите длину и ширину дома.');
        }

        $disk = $this->storage->disk('local');
        $crop = $this->cropper->crop($disk->path($floor->image_path), $x, $y, $w, $h);
        $oldPath = $floor->image_path;
        $newPath = $this->folder($floor->project).'/'.Str::uuid()->toString().'.png';
        $this->putFile($newPath, $crop['path']);
        @unlink($crop['path']);

        $removed = $this->db->transaction(function () use ($floor, $crop, $newPath, $x, $y, $w, $h, $lengthMm, $widthMm): int {
            $floor->update([
                'image_path' => $newPath,
                'image_width' => $crop['width'],
                'image_height' => $crop['height'],
                'frame_x' => $x - $crop['offset_x'],
                'frame_y' => $y - $crop['offset_y'],
                'frame_w' => $w,
                'frame_h' => $h,
                'length_mm' => $lengthMm,
                'width_mm' => $widthMm,
            ]);
            $removed = 0;
            foreach ($floor->devices()->get() as $device) {
                $dx = $device->x - $crop['offset_x'];
                $dy = $device->y - $crop['offset_y'];
                if ($dx < 0 || $dy < 0 || $dx > $crop['width'] || $dy > $crop['height']) {
                    $device->delete();
                    $removed++;

                    continue;
                }
                $device->update(['x' => $dx, 'y' => $dy]);
            }

            return $removed;
        });
        $disk->delete($oldPath);

        return $removed;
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
        $floor = $this->storeFloor($document->project, $name, $image, null);
        // Чертёж из CAD — лист в натуральную величину, планы — 1:100 (решение 05.12.2026).
        $floor->update(['drawing_scale' => self::DEFAULT_DRAWING_SCALE, 'image_dpi' => $this->converter->pdfDpi()]);

        return $floor;
    }

    /**
     * Трасса группы, проведённая вручную: заменяет прежнюю ручную трассу этой группы на этаже.
     *
     * @param  list<array{0: int, 1: int}>  $points
     */
    public function saveRoute(DesignFloor $floor, int $group, array $points): void
    {
        $floor->routes()->updateOrCreate(['group_no' => $group], ['points' => $points, 'lines' => [$points]]);
    }

    /** Вернуть трассу, которую ведёт программа. */
    public function resetRoute(DesignFloor $floor, int $group): void
    {
        $floor->routes()->where('group_no', $group)->delete();
    }

    public function setDrawingScale(DesignFloor $floor, int $scale): void
    {
        $floor->update(['drawing_scale' => $scale]);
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
     * Заменяет список устройств (и комнат, и нарисованных трасс, если прислали) этажа целиком.
     *
     * @param  list<array{kind: DeviceKind, x: int, y: int, group: int|null, key: int|null}>  $devices
     * @param  list<array{kind: RoomKind, x: int, y: int, w: int, h: int}>|null  $rooms
     * @param  list<array{group: int, lines: list<list<array{0: int, 1: int}>>}>|null  $routes
     */
    public function saveLayout(DesignFloor $floor, array $devices, ?array $rooms = null, ?array $routes = null): void
    {
        $this->db->transaction(function () use ($floor, $devices, $rooms, $routes): void {
            if ($routes !== null) {
                // Нарисованные трассы заменяют прежние: группы без линий ведёт программа.
                $floor->routes()->delete();
                foreach ($routes as $route) {
                    $floor->routes()->create(['group_no' => $route['group'], 'points' => $route['lines'][0] ?? [], 'lines' => $route['lines']]);
                }
            }
            if ($rooms !== null) {
                $floor->rooms()->delete();
                foreach ($rooms as $room) {
                    $floor->rooms()->create(['kind' => $room['kind'], 'x' => $room['x'], 'y' => $room['y'], 'w' => $room['w'], 'h' => $room['h']]);
                }
            }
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
                    'key_no' => $device['key'],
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
