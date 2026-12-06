<?php

declare(strict_types=1);

namespace App\Services\Design\Sheets;

use App\Enums\DeviceKind;
use GdImage;

/**
 * Условные графические обозначения по ГОСТ 21.210-2014 (упрощённо, как в ручном проекте 03.12):
 * светильник — круг с крестом, наружный — круг с точкой, выключатель — точка с флажком,
 * розетка — полукруг к стене с отводом (IP44 — залитый), щит — прямоугольник с залитой половиной.
 */
class GostSymbols
{
    /**
     * Рисует обозначение с центром (x, y); r — «радиус» значка в пикселях.
     * $wall — где стена от точки, градусы GD (0 — справа, 90 — снизу, 180 — слева, 270 — сверху):
     * розетка рисуется полукругом, открытым к стене, с отводом в комнату (как у владельца 05.12).
     */
    public function draw(GdImage $image, DeviceKind $kind, int $x, int $y, int $r, int $ink, int $paper, int $wall = 0): void
    {
        $d = 2 * $r;
        switch ($kind) {
            case DeviceKind::Lamp:
                imagefilledellipse($image, $x, $y, $d, $d, $paper);
                imageellipse($image, $x, $y, $d, $d, $ink);
                $k = (int) round($r * 0.7);
                imageline($image, $x - $k, $y - $k, $x + $k, $y + $k, $ink);
                imageline($image, $x - $k, $y + $k, $x + $k, $y - $k, $ink);
                break;
            case DeviceKind::LampOutdoor:
                imagefilledellipse($image, $x, $y, $d, $d, $paper);
                imageellipse($image, $x, $y, $d, $d, $ink);
                imagefilledellipse($image, $x, $y, (int) round($r * 0.9), (int) round($r * 0.9), $ink);
                break;
            case DeviceKind::Switch:
                imagefilledellipse($image, $x, $y, (int) round($r * 1.1), (int) round($r * 1.1), $ink);
                imageline($image, $x, $y, $x + (int) round($r * 1.3), $y - (int) round($r * 1.3), $ink);
                imageline($image, $x + (int) round($r * 1.3), $y - (int) round($r * 1.3), $x + (int) round($r * 1.8), $y - (int) round($r * 0.8), $ink);
                break;
            case DeviceKind::Switch2:
                // Двухклавишный (ГОСТ 21.210): точка и отвод с двумя штрихами.
                imagefilledellipse($image, $x, $y, (int) round($r * 1.1), (int) round($r * 1.1), $ink);
                imageline($image, $x, $y, $x + (int) round($r * 1.3), $y - (int) round($r * 1.3), $ink);
                imageline($image, $x + (int) round($r * 1.3), $y - (int) round($r * 1.3), $x + (int) round($r * 1.8), $y - (int) round($r * 0.8), $ink);
                imageline($image, $x + (int) round($r * 0.8), $y - (int) round($r * 0.8), $x + (int) round($r * 1.3), $y - (int) round($r * 0.3), $ink);
                break;
            case DeviceKind::Socket:
            case DeviceKind::SocketIp44:
                // Полукруг выпуклостью в комнату, концами к стене; отвод из середины дуги — в комнату.
                // IP44 — залитый полукруг.
                $from = $wall + 90;
                $to = $wall + 270;
                if ($kind === DeviceKind::SocketIp44) {
                    imagefilledarc($image, $x, $y, $d, $d, $from, $to, $ink, IMG_ARC_PIE);
                } else {
                    imagearc($image, $x, $y, $d, $d, $from, $to, $ink);
                }
                $back = deg2rad($wall + 180);
                imageline(
                    $image,
                    $x + (int) round(cos($back) * $r), $y + (int) round(sin($back) * $r),
                    $x + (int) round(cos($back) * $r * 1.9), $y + (int) round(sin($back) * $r * 1.9),
                    $ink,
                );
                break;
            case DeviceKind::PowerOutlet:
            case DeviceKind::Stove:
                $h = (int) round($r * 0.7);
                imagefilledrectangle($image, $x - $r, $y - $h, $x + $r, $y + $h, $paper);
                imagerectangle($image, $x - $r, $y - $h, $x + $r, $y + $h, $ink);
                imageline($image, $x - $r, $y + $h, $x + $r, $y - $h, $ink);
                if ($kind === DeviceKind::Stove) {
                    imageline($image, $x - $r, $y - $h, $x + $r, $y + $h, $ink);
                }
                break;
            case DeviceKind::Panel:
                $w = (int) round($r * 2.4);
                imagefilledrectangle($image, $x - $w, $y - $r, $x + $w, $y + $r, $paper);
                imagefilledrectangle($image, $x - $w, $y - $r, $x, $y + $r, $ink);
                imagerectangle($image, $x - $w, $y - $r, $x + $w, $y + $r, $ink);
                break;
            case DeviceKind::JunctionBox:
                // Коробка ответвительная: квадрат с точкой.
                imagefilledrectangle($image, $x - $r, $y - $r, $x + $r, $y + $r, $paper);
                imagerectangle($image, $x - $r, $y - $r, $x + $r, $y + $r, $ink);
                imagefilledellipse($image, $x, $y, (int) round($r * 0.6), (int) round($r * 0.6), $ink);
                break;
            case DeviceKind::Riser:
                imagefilledellipse($image, $x, $y, $d, $d, $paper);
                imageellipse($image, $x, $y, $d, $d, $ink);
                $k = (int) round($r * 0.6);
                imageline($image, $x - $k, $y + $k, $x + $k, $y - $k, $ink);
                break;
            default:
                // Слаботочка: квадрат с буквой рисует вызывающий; здесь — рамка.
                imagefilledrectangle($image, $x - $r, $y - $r, $x + $r, $y + $r, $paper);
                imagerectangle($image, $x - $r, $y - $r, $x + $r, $y + $r, $ink);
        }
    }

    /** Значок для таблицы условных обозначений: PNG во временном файле. */
    public function icon(DeviceKind $kind): string
    {
        $image = imagecreatetruecolor(120, 60);
        $paper = (int) imagecolorallocate($image, 255, 255, 255);
        $ink = (int) imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $paper);
        imagesetthickness($image, 3);
        $this->draw($image, $kind, 62, 30, 14, $ink, $paper);
        $path = sys_get_temp_dir().'/sheet-icon-'.$kind->value.'-'.bin2hex(random_bytes(4)).'.png';
        imagepng($image, $path);

        return $path;
    }
}
