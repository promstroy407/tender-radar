<?php

declare(strict_types=1);

namespace App\Services\Design;

use App\Enums\DeviceKind;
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

    public function addFloor(DesignProject $project, string $name, UploadedFile $plan, int $page = 1): DesignFloor
    {
        $source = (string) $plan->getRealPath();
        $image = $this->converter->prepare($source, (string) $plan->getClientOriginalExtension(), $page);

        $path = $this->folder($project).'/'.Str::uuid()->toString().'.'.$image['extension'];
        $stream = fopen($image['path'], 'rb');
        if ($stream === false) {
            throw new PlanImageException('Не удалось прочитать картинку плана.');
        }
        $this->storage->disk('local')->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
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
