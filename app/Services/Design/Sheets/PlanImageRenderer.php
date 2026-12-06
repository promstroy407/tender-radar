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
        private readonly GostSymbols $symbols,
    ) {}

    /**
     * Путь к временному PNG; удалить после использования. Подложка бледнее, чтобы трассы
     * и обозначения читались; на листе — только устройства и группы своего вида (свет или розетки).
     */
    public function render(DesignFloor $floor, ProjectCalculation $calculation, PlanSheetKind $sheet): string
    {
        $data = @file_get_contents($this->storage->disk('local')->path($floor->image_path));
        $image = $data === false ? false : @imagecreatefromstring($data);
        if ($image === false) {
            throw new PlanImageException('План этажа «'.$floor->name.'» не открылся.');
        }
        // Поиску стен нужен цвет пикселя, а не номер в палитре.
        imagepalettetotruecolor($image);
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        // Подложка архитектора — серым на 55 %.
        imagefilledrectangle($canvas, 0, 0, imagesx($canvas), imagesy($canvas), (int) imagecolorallocatealpha($canvas, 255, 255, 255, 57));
        $original = $image;

        // Размер значков — от размера дома на листе: ~3,5 мм на А3.
        $area = $this->area($floor);
        $unit = max($area === null ? max(imagesx($canvas), imagesy($canvas)) : max($area[2], $area[3]), 300) / 300;
        $font = resource_path('fonts/osifont.ttf');
        imageantialias($canvas, false);

        imagesetthickness($canvas, max(2, (int) round($unit * 0.8)));
        foreach ($calculation->groups as $group) {
            $lines = $group->routes[$floor->id] ?? [];
            if ($lines === [] || ! $sheet->showsGroup($group)) {
                continue;
            }
            $color = $this->color($canvas, $this->colors->route($group));
            foreach ($lines as $points) {
                $previous = null;
                foreach ($points as $point) {
                    if ($previous !== null) {
                        imageline($canvas, $previous[0], $previous[1], $point[0], $point[1], $color);
                    }
                    $previous = $point;
                }
            }
            $label = $lines[0][1] ?? $lines[0][0];
            imagettftext($canvas, $unit * 3.2, 0, (int) ($label[0] + $unit * 3), (int) ($label[1] - $unit * 3), $color, $font, 'гр.'.$group->number);
        }

        $paper = $this->color($canvas, '#ffffff');
        $ink = $this->color($canvas, '#000000');
        imagesetthickness($canvas, max(1, (int) round($unit * 0.45)));
        foreach ($floor->devices as $device) {
            if ($sheet->shows($device->kind)) {
                $wall = in_array($device->kind, [DeviceKind::Socket, DeviceKind::SocketIp44], true)
                    ? $this->wallDirection($original, $device->x, $device->y, (int) round($unit * 12))
                    : 0;
                $this->symbols->draw($canvas, $device->kind, $device->x, $device->y, (int) round($unit * 2.2), $ink, $paper, $wall);
                // Клавиша двухклавишного выключателя, от которой горит светильник: «а» или «б».
                if ($device->key_no !== null) {
                    imagettftext($canvas, $unit * 3.0, 0, (int) ($device->x + $unit * 2.6), (int) ($device->y + $unit * 4.2), $ink, $font, $device->key_no === 1 ? 'а' : 'б');
                }
            }
        }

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
     * В какую сторону ближайшая стена: по четырём направлениям ищем первый тёмный пиксель
     * на исходном плане (стены на чертеже — самые тёмные линии рядом с розеткой).
     * Возвращает угол GD: 0 — справа, 90 — снизу, 180 — слева, 270 — сверху.
     */
    private function wallDirection(\GdImage $image, int $x, int $y, int $reach): int
    {
        $best = 270;
        $bestDistance = PHP_INT_MAX;
        foreach ([0 => [1, 0], 90 => [0, 1], 180 => [-1, 0], 270 => [0, -1]] as $angle => [$dx, $dy]) {
            for ($step = 2; $step <= $reach; $step++) {
                $px = $x + $dx * $step;
                $py = $y + $dy * $step;
                if ($px < 0 || $py < 0 || $px >= imagesx($image) || $py >= imagesy($image)) {
                    break;
                }
                $rgb = imagecolorat($image, $px, $py);
                $light = (($rgb >> 16) & 0xFF) * 0.3 + (($rgb >> 8) & 0xFF) * 0.59 + ($rgb & 0xFF) * 0.11;
                if ($light < 110) {
                    if ($step < $bestDistance) {
                        $best = $angle;
                        $bestDistance = $step;
                    }
                    break;
                }
            }
        }

        return $best;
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
