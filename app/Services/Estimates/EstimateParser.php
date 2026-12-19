<?php

declare(strict_types=1);

namespace App\Services\Estimates;

use App\Enums\EstimateFileStatus;
use App\Enums\LineMatch;
use App\Models\EstimateFile;
use App\Models\EstimateLine;
use App\Models\EstimateMaterial;
use App\Models\PriceItem;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Разбор одного файла: строки таблицы → позиции → сопоставление с прайсом.
 * Повторный разбор заменяет позиции файла (ручные сопоставления сбрасываются).
 */
class EstimateParser
{
    public function __construct(
        private readonly DocumentReader $reader,
        private readonly TableExtractor $extractor,
        private readonly PriceMatcher $matcher,
        private readonly NormativeTotalsExtractor $normative,
        private readonly ResourceExtractor $resources,
        private readonly TzDraftExtractor $tz,
        private readonly FilesystemFactory $storage,
        private readonly ConnectionInterface $db,
    ) {}

    public function parse(EstimateFile $file): void
    {
        try {
            $path = $this->storage->disk('local')->path($file->path);
            $tables = $this->reader->read($path, $file->extension());

            // Листы без шапки в книге, где шапка есть, — служебные данные сметной программы
            // (Smeta.RU хранит там ту же смету ещё раз): их строки не считаем.
            $withHeader = array_values(array_filter($tables, fn (array $rows): bool => $this->extractor->hasHeader($rows)));
            // В книге со сметой (лист с шифрами расценок) другие листы — её же ведомость
            // объёмов и ресурсов (закупка 3431): позиции берём только со сметы.
            $estimateSheets = array_values(array_filter($withHeader, fn (array $rows): bool => $this->extractor->hasCodeColumn($rows)));
            $lines = [];
            foreach ($estimateSheets !== [] ? $estimateSheets : ($withHeader !== [] ? $withHeader : $tables) as $rows) {
                array_push($lines, ...$this->extractor->extract($rows));
            }

            $totals = $this->normative->extract($tables);
            $isEstimate = $totals !== null || $estimateSheets !== [];

            // ТЗ в Word без таблицы объёмов: черновик работ по тексту («Длина – 113 м», «Количество – 2 шт»).
            if ($lines === [] && $totals === null && $file->extension() === 'docx') {
                $lines = $this->tz->extract($this->reader->paragraphs($path));
                if ($lines === []) {
                    throw new EstimateReadException('В документе не нашли ни таблицы объёмов, ни строк «Длина – … м», «Количество – … шт». Добавьте работы вручную.');
                }
            }

            if ($lines === [] && $totals === null) {
                throw new EstimateReadException('Позиций не нашли: нужна таблица с наименованием, единицей и количеством.');
            }

            // Нормативная смета заказчика: работы — строки ГЭСН/ФЕР/ТЕР (материалы и итоги
            // разделов в позиции не попадают), материалы и оборудование — с их стоимостью.
            $materials = [];
            if ($totals !== null) {
                $lines = $this->resources->works($tables);
                $materials = $this->resources->materials($tables);
            }

            $this->store($file, $lines, $totals, $materials, $isEstimate);
        } catch (EstimateReadException $e) {
            $this->fail($file, $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $this->fail($file, 'Ошибка при чтении файла: '.$e->getMessage());
        }
    }

    /**
     * @param  list<ExtractedLine>  $lines
     * @param  list<ExtractedMaterial>  $materials
     */
    private function store(EstimateFile $file, array $lines, ?NormativeTotals $totals, array $materials, bool $isEstimate): void
    {
        $items = PriceItem::query()->where('is_active', true)->get();
        $now = now();

        $this->db->transaction(function () use ($file, $lines, $items, $now, $totals, $materials, $isEstimate): void {
            $file->lines()->delete();
            $file->materials()->delete();

            $resourceRows = [];
            foreach ($materials as $position => $material) {
                $resourceRows[] = [
                    'estimate_id' => $file->estimate_id,
                    'estimate_file_id' => $file->id,
                    'position' => $position + 1,
                    'code' => $material->code,
                    'name' => $material->name,
                    'unit' => $material->unit,
                    'quantity_milli' => $material->quantityMilli,
                    'total_kopecks' => $material->totalKopecks,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($resourceRows, 500) as $chunk) {
                EstimateMaterial::query()->insert($chunk);
            }

            $rows = [];
            foreach ($lines as $position => $line) {
                $item = $this->matcher->match($line->name, $line->unit, $items);
                $rows[] = [
                    'estimate_id' => $file->estimate_id,
                    'estimate_file_id' => $file->id,
                    'position' => $position + 1,
                    'name' => $line->name,
                    'unit' => $line->unit === null ? null : mb_substr($line->unit, 0, 32),
                    'quantity_milli' => $line->quantityMilli,
                    'material_kopecks' => $line->materialKopecks,
                    'price_item_id' => $item?->id,
                    'match' => LineMatch::Auto->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                EstimateLine::query()->insert($chunk);
            }

            $file->forceFill([
                'status' => EstimateFileStatus::Parsed,
                'error' => null,
                'norm_total_kopecks' => $totals?->totalKopecks,
                'norm_materials_kopecks' => $totals?->materialsKopecks,
                'norm_equipment_kopecks' => $totals?->equipmentKopecks,
                'is_estimate' => $isEstimate,
            ])->save();
        });
    }

    private function fail(EstimateFile $file, string $message): void
    {
        $file->lines()->delete();
        $file->materials()->delete();
        $file->forceFill([
            'status' => EstimateFileStatus::Failed,
            'error' => mb_substr($message, 0, 1000),
            'norm_total_kopecks' => null,
            'norm_materials_kopecks' => null,
            'norm_equipment_kopecks' => null,
            'is_estimate' => false,
        ])->save();
    }
}
