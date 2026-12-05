<?php

declare(strict_types=1);

namespace App\Services\Design\Sheets;

use App\Enums\DeviceKind;
use App\Models\DesignFloor;
use App\Services\Design\Calculation\GroupColors;
use App\Services\Design\Calculation\ProjectCalculation;
use App\Services\Design\PlanImageException;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;

/**
 * Картинка плана для листа: подложка, трассы групп цветом группы, обозначения устройств
 * и номера групп. Рисуется GD поверх картинки этажа; лишнее вокруг дома обрезается.
 */
class PlanImageRenderer
{
    public function __construct(
        private readonly FilesystemFactory $storage,
        private readonly GroupColors $colors,
    ) {}

    /** Путь к временному PNG; удалить после использования. */
    public function render(DesignFloor $floor, ProjectCalculation $calculation): string
    {
        $data = @file_get_contents($this->storage->disk('local')->path($floor->image_path));
        $image = $data === false ? false : @imagecreatefromstring($data);
        if ($image === false) {
            throw new PlanImageException('План этажа «'.$floor->name.'» не открылся.');
        }
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        // Размер значков — от размера листа: на А3 кружок ~4 мм при любой картинке.
        $unit = max(imagesx($canvas), imagesy($canvas)) / 400;
        $font = resource_path('fonts/osifont.ttf');
        imagesetthickness($canvas, max(2, (int) round($unit * 0.9)));
        imageantialias($canvas, false);

        foreach ($calculation->groups as $group) {
            $points = $group->routes[$floor->id] ?? null;
            if ($points === null) {
                continue;
            }
            $color = $this->color($canvas, $this->colors->for($group->number));
            $previous = null;
            foreach ($points as $point) {
                if ($previous !== null) {
                    imageline($canvas, $previous[0], $previous[1], $point[0], $previous[1], $color);
                    imageline($canvas, $point[0], $previous[1], $point[0], $point[1], $color);
                }
                $previous = $point;
            }
            $label = $points[1] ?? $points[0];
            imagettftext($canvas, $unit * 3.2, 0, (int) ($label[0] + $unit * 3), (int) ($label[1] - $unit * 3), $color, $font, 'гр.'.$group->number);
        }

        $white = $this->color($canvas, '#ffffff');
        $ink = $this->color($canvas, '#111111');
        $radius = (int) round($unit * 2.6);
        foreach ($floor->devices as $device) {
            if ($device->kind === DeviceKind::Riser) {
                imagefilledrectangle($canvas, $device->x - $radius, $device->y - $radius, $device->x + $radius, $device->y + $radius, $white);
                imagerectangle($canvas, $device->x - $radius, $device->y - $radius, $device->x + $radius, $device->y + $radius, $ink);
            } else {
                imagefilledellipse($canvas, $device->x, $device->y, 2 * $radius, 2 * $radius, $white);
                imageellipse($canvas, $device->x, $device->y, 2 * $radius, 2 * $radius, $ink);
            }
            $mark = $device->kind->mark();
            $size = $unit * (mb_strlen($mark) > 2 ? 1.7 : 2.2);
            $box = imagettfbbox($size, 0, $font, $mark);
            $w = $box === false ? 0 : $box[2] - $box[0];
            imagettftext($canvas, $size, 0, (int) ($device->x - $w / 2), (int) ($device->y + $size / 2), $ink, $font, $mark);
        }

        $area = $this->area($floor);
        if ($area !== null) {
            $cropped = imagecrop($canvas, [
                'x' => max(0, $area[0]),
                'y' => max(0, $area[1]),
                'width' => min(imagesx($canvas) - max(0, $area[0]), $area[2]),
                'height' => min(imagesy($canvas) - max(0, $area[1]), $area[3]),
            ]);
            if ($cropped !== false) {
                $canvas = $cropped;
            }
        }

        $path = sys_get_temp_dir().'/sheet-plan-'.bin2hex(random_bytes(6)).'.png';
        imagepng($canvas, $path, 6);

        return $path;
    }

    /**
     * Что показать на листе: рамку дома, а без неё — место, где расставлено оборудование
     * (на листе архитектора кроме плана есть штамп, экспликация и разрезы).
     *
     * @return array{0: int, 1: int, 2: int, 3: int}|null x, y, ширина, высота
     */
    private function area(DesignFloor $floor): ?array
    {
        if ($floor->frame_w !== null && $floor->frame_h !== null) {
            $margin = (int) round(max($floor->frame_w, $floor->frame_h) * 0.06);

            return [(int) $floor->frame_x - $margin, (int) $floor->frame_y - $margin, $floor->frame_w + 2 * $margin, $floor->frame_h + 2 * $margin];
        }
        if ($floor->devices->isEmpty()) {
            return null;
        }
        $xs = $floor->devices->pluck('x');
        $ys = $floor->devices->pluck('y');
        $minX = (int) $xs->min();
        $minY = (int) $ys->min();
        $w = (int) $xs->max() - $minX;
        $h = (int) $ys->max() - $minY;
        $margin = (int) round(max($w, $h, 200) * 0.25);

        return [$minX - $margin, $minY - $margin, $w + 2 * $margin, $h + 2 * $margin];
    }

    private function color(\GdImage $image, string $hex): int
    {
        $rgb = array_map(fn (string $pair): int => max(0, min(255, (int) hexdec($pair))), str_split(substr($hex, 1, 6), 2));

        return (int) imagecolorallocate($image, $rgb[0] ?? 0, $rgb[1] ?? 0, $rgb[2] ?? 0);
    }
}
