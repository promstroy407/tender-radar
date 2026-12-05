<?php

declare(strict_types=1);

namespace App\Services\Design;

use GdImage;

/**
 * Обрезка плана вокруг рамки дома и чистый лист для этажа без плана (GD).
 * Пишет PNG во временный файл и возвращает его путь и размер.
 */
class PlanImageCropper
{
    /** Поле вокруг рамки: 8 % большей стороны, но не меньше 40 px — видно стены и выноски. */
    private const float MARGIN_SHARE = 0.08;

    private const int MARGIN_MIN_PX = 40;

    /** Чистый лист: 1 px = 10 мм, поле 60 px. */
    private const int BLANK_MM_PER_PX = 10;

    private const int BLANK_MARGIN_PX = 60;

    /**
     * @return array{path: string, width: int, height: int, offset_x: int, offset_y: int}
     */
    public function crop(string $source, int $x, int $y, int $w, int $h): array
    {
        $image = $this->open($source);
        $fullW = imagesx($image);
        $fullH = imagesy($image);
        $margin = max(self::MARGIN_MIN_PX, (int) round(max($w, $h) * self::MARGIN_SHARE));
        $left = max(0, $x - $margin);
        $top = max(0, $y - $margin);
        $right = min($fullW, $x + $w + $margin);
        $bottom = min($fullH, $y + $h + $margin);

        $cropped = imagecrop($image, ['x' => $left, 'y' => $top, 'width' => max(1, $right - $left), 'height' => max(1, $bottom - $top)]);
        if ($cropped === false) {
            throw new PlanImageException('Не удалось обрезать план по рамке.');
        }

        return ['path' => $this->save($cropped), 'width' => imagesx($cropped), 'height' => imagesy($cropped), 'offset_x' => $left, 'offset_y' => $top];
    }

    /**
     * Чистый лист с прямоугольником дома заданных размеров — если плана нет.
     *
     * @return array{path: string, width: int, height: int, frame_x: int, frame_y: int, frame_w: int, frame_h: int}
     */
    public function blank(int $lengthMm, int $widthMm): array
    {
        $frameW = max(1, intdiv($lengthMm, self::BLANK_MM_PER_PX));
        $frameH = max(1, intdiv($widthMm, self::BLANK_MM_PER_PX));
        $width = $frameW + 2 * self::BLANK_MARGIN_PX;
        $height = $frameH + 2 * self::BLANK_MARGIN_PX;

        $image = imagecreatetruecolor($width, $height);
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        $ink = (int) imagecolorallocate($image, 40, 40, 40);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $white);
        imagesetthickness($image, 4);
        $m = self::BLANK_MARGIN_PX;
        imagerectangle($image, $m, $m, $m + $frameW, $m + $frameH, $ink);
        // Размеры подписаны цифрами в мм: по верху — длина, слева — ширина.
        imagestring($image, 5, $m + intdiv($frameW, 2) - 20, $m - 30, (string) $lengthMm, $ink);
        imagestringup($image, 5, $m - 34, $m + intdiv($frameH, 2) + 20, (string) $widthMm, $ink);

        return ['path' => $this->save($image), 'width' => $width, 'height' => $height, 'frame_x' => $m, 'frame_y' => $m, 'frame_w' => $frameW, 'frame_h' => $frameH];
    }

    private function open(string $path): GdImage
    {
        $data = @file_get_contents($path);
        $image = $data === false ? false : @imagecreatefromstring($data);
        if ($image === false) {
            throw new PlanImageException('Картинка плана не открылась.');
        }

        return $image;
    }

    private function save(GdImage $image): string
    {
        $path = sys_get_temp_dir().'/plan-'.bin2hex(random_bytes(6)).'.png';
        if (! imagepng($image, $path, 6)) {
            throw new PlanImageException('Не удалось сохранить план.');
        }

        return $path;
    }
}
