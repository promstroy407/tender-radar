<?php

declare(strict_types=1);

namespace App\Services\Design;

use Illuminate\Process\Factory as ProcessFactory;

/**
 * Готовит картинку плана: PDF — выбранная страница в PNG (pdftoppm, 200 dpi),
 * картинка — как есть. Возвращает путь к картинке и её размер в пикселях.
 */
class PlanImageConverter
{
    /**
     * 200 dpi: на А3 это ~3300 px. На листе часто несколько планов — после обрезки
     * по рамке дома у одного плана остаётся ~1000–1500 px, линии видны при приближении.
     */
    private const PDF_DPI = 200;

    public function pdfDpi(): int
    {
        return self::PDF_DPI;
    }

    /** Миниатюры страниц для выбора: А3 — около 650 px. */
    private const THUMB_DPI = 40;

    public function __construct(
        private readonly ProcessFactory $process,
    ) {}

    /**
     * @return array{path: string, extension: string, width: int, height: int}
     */
    public function prepare(string $source, string $extension, int $page = 1): array
    {
        $extension = strtolower($extension);
        $path = $source;

        if ($extension === 'pdf') {
            $base = sys_get_temp_dir().'/plan-'.bin2hex(random_bytes(6));
            $result = $this->process->newPendingProcess()->timeout(120)->run([
                'pdftoppm', '-r', (string) self::PDF_DPI, '-png', '-f', (string) $page, '-l', (string) $page, '-singlefile', $source, $base,
            ]);
            if (! $result->successful() || ! is_file($base.'.png')) {
                throw new PlanImageException('PDF не открылся или в нём нет страницы '.$page.'. Проверьте номер страницы или загрузите план картинкой.');
            }
            $path = $base.'.png';
            $extension = 'png';
        }

        $size = @getimagesize($path);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new PlanImageException('Это не картинка плана. Загрузите PDF, PNG или JPG.');
        }

        return ['path' => $path, 'extension' => $extension === 'jpeg' ? 'jpg' : $extension, 'width' => $size[0], 'height' => $size[1]];
    }

    /**
     * Миниатюры всех страниц PDF (40 dpi — видно, где какой план).
     *
     * @return list<string> пути к PNG во временной папке, по порядку страниц
     */
    public function thumbnails(string $pdf): array
    {
        $dir = sys_get_temp_dir().'/pages-'.bin2hex(random_bytes(6));
        if (! mkdir($dir) && ! is_dir($dir)) {
            throw new PlanImageException('Не удалось подготовить страницы PDF.');
        }
        $result = $this->process->newPendingProcess()->timeout(300)->run([
            'pdftoppm', '-r', (string) self::THUMB_DPI, '-png', $pdf, $dir.'/p',
        ]);
        $files = glob($dir.'/p-*.png') ?: [];
        if (! $result->successful() || $files === []) {
            throw new PlanImageException('PDF не открылся. Сохраните файл заново или загрузите планы картинками.');
        }
        natsort($files);

        return array_values($files);
    }
}
