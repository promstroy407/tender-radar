<?php

declare(strict_types=1);

namespace App\Services\Estimates;

use App\Enums\LineMatch;
use App\Models\Estimate;
use App\Models\EstimateFile;
use App\Models\EstimateLine;
use App\Models\PriceItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * Считает быструю смету — только работы:
 *  - из нормативных смет заказчика (ГЭСН): итог минус материалы и оборудование;
 *  - позиции ведомостей — по нормативной цене прайса в регионе тендера (ГЭСН),
 *    а без нормы — по цене, вписанной вручную.
 * Материалы считаются отдельно (стоимость из сметы заказчика сохраняется в позициях).
 */
class EstimateCalculator
{
    /** Сколько самых дорогих работ показывать в просчёте. */
    private const TOP_LINES = 15;

    public function __construct(
        private readonly PriceResolver $prices,
        private readonly LineFilter $filter,
        private readonly QuantitySanity $sanity,
    ) {}

    /**
     * @param  Collection<int, EstimateLine>  $lines  с загруженным priceItem
     */
    public function summarize(Estimate $estimate, Collection $lines): EstimateSummary
    {
        $work = $priced = $unmatched = $noPrice = $skipped = $suspicious = 0;
        $bySection = [];
        $top = [];
        $unpriced = [];
        $regionCode = $estimate->regionCode();
        $marketLines = $marketKopecks = 0;

        // Одни и те же объёмы описывают смета, её ведомость объёмов и проект — считаем
        // один источник, самый надёжный из тех, где есть позиции: смета с итогами,
        // затем смета с шифрами расценок, затем остальное.
        $rank = [];
        foreach ($estimate->files as $file) {
            /** @var EstimateFile $file */
            $rank[$file->id] = $file->sourceRank();
        }
        // Работы, добавленные вручную (без файла), считаются всегда.
        $fromFiles = $lines->filter(fn (EstimateLine $line): bool => $line->estimate_file_id !== null);
        $best = (int) ($fromFiles->map(fn (EstimateLine $line): int => $rank[(int) $line->estimate_file_id] ?? 0)->max() ?? 0);
        $lines = $lines->filter(fn (EstimateLine $line): bool => $line->estimate_file_id === null
            || ($rank[$line->estimate_file_id] ?? 0) === $best)->values();

        foreach ($lines as $line) {
            // Мусор разбора, прочитанный до появления фильтра, тоже не показываем и не считаем.
            if ($line->match === LineMatch::Skip || ($line->priceItem === null && $this->filter->isJunk($line->name, $line->unit))) {
                $skipped++;

                continue;
            }

            // Невозможное количество — ошибка разбора: не считаем, просим проверить.
            if ($this->sanity->isImpossible($line->quantity_milli, $line->unit)) {
                $suspicious++;
                $this->addUnpriced($unpriced, $line, $line->priceItem, ' — проверить количество');

                continue;
            }

            $lineWork = $line->priceItem === null ? null
                : $line->workKopecks($this->prices->unitPrice($line->priceItem, $regionCode));

            if ($line->priceItem === null) {
                $unmatched++;
                $this->addUnpriced($unpriced, $line, null);
            } elseif ($lineWork === null) {
                $noPrice++;
                $this->addUnpriced($unpriced, $line, $line->priceItem);
            } else {
                $priced++;
                $work += $lineWork;
                $market = $this->prices->isMarket($line->priceItem, $regionCode);
                if ($market) {
                    $marketLines++;
                    $marketKopecks += $lineWork;
                }

                $section = $line->priceItem->section;
                $bySection[$section->value] ??= ['section' => $section, 'kopecks' => 0, 'lines' => 0];
                $bySection[$section->value]['kopecks'] += $lineWork;
                $bySection[$section->value]['lines']++;
                $top[] = ['name' => $line->name, 'quantity_milli' => $line->quantity_milli, 'unit' => $line->unit, 'kopecks' => $lineWork, 'market' => $market];
            }
        }

        $normative = $normativeFiles = 0;
        foreach ($estimate->files as $file) {
            /** @var EstimateFile $file */
            $totals = $file->normativeTotals();
            if ($totals !== null) {
                $normative += $totals->worksKopecks();
                $normativeFiles++;
            }
        }

        return new EstimateSummary(
            normativeKopecks: $normative,
            normativeFiles: $normativeFiles,
            priceListKopecks: $work,
            contractKopecks: $estimate->contract->amount_kopecks ?? 0,
            linesTotal: $lines->count(),
            linesPriced: $priced,
            linesMarket: $marketLines,
            marketKopecks: $marketKopecks,
            linesUnmatched: $unmatched,
            linesNoPrice: $noPrice,
            linesSkipped: $skipped,
            linesSuspicious: $suspicious,
            sections: $this->sortByKopecks(array_values($bySection)),
            topLines: array_slice($this->sortByKopecks($top), 0, self::TOP_LINES),
            unpriced: array_values($unpriced),
        );
    }

    /**
     * Одинаковые строки (имя + единица) складываются: в проекте одна позиция
     * часто стоит на нескольких листах.
     *
     * @param  array<string, array{name: string, quantity_milli: int, unit: string|null, price_item: PriceItem|null}>  $unpriced
     */
    private function addUnpriced(array &$unpriced, EstimateLine $line, ?PriceItem $item, string $note = ''): void
    {
        $key = mb_strtolower(trim($line->name)).'|'.mb_strtolower((string) $line->unit).$note;
        $unpriced[$key] ??= ['name' => $line->name.$note, 'quantity_milli' => 0, 'unit' => $line->unit, 'price_item' => $item];
        $unpriced[$key]['quantity_milli'] += $line->quantity_milli;
    }

    /**
     * @template T of array{kopecks: int}
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    private function sortByKopecks(array $rows): array
    {
        usort($rows, fn (array $a, array $b): int => $b['kopecks'] <=> $a['kopecks']);

        return $rows;
    }
}
