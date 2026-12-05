<?php

declare(strict_types=1);

namespace App\Services\Design;

use Illuminate\Process\Factory as ProcessFactory;

/**
 * Готовит картинку плана: PDF — выбранная страница в PNG (pdftoppm, 150 dpi),
 * картинка — как есть. Возвращает путь к картинке и её размер в пикселях.
 */
class PlanImageConverter
{
    /** 150 dpi: на А3 это ~2500 px — линии видны, файл не огромный. */
    private const PDF_DPI = 150;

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
}
