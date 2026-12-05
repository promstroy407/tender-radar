<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Models\Material;
use App\Services\Design\Calculation\MaterialLine;

/**
 * Цены к ведомости материалов проекта. Материал, которого ещё нет в справочнике,
 * добавляется туда сам (с названием из расчёта) — останется вписать ссылки на магазины.
 */
class ProjectMaterials
{
    public function __construct(private readonly MaterialPricing $pricing) {}

    /**
     * @param  list<MaterialLine>  $lines
     */
    public function estimate(array $lines): MaterialEstimate
    {
        $codes = array_map(fn (MaterialLine $line): string => $line->code, $lines);
        $materials = Material::query()->whereIn('code', $codes)->with('offers')->get()->keyBy('code');

        $rows = [];
        $total = 0;
        $unpriced = 0;
        foreach ($lines as $line) {
            $material = $materials->get($line->code);
            if ($material === null) {
                $material = Material::query()->create(['code' => $line->code, 'name' => $line->name, 'unit' => $line->unit]);
                $material->setRelation('offers', $material->offers()->get());
            }
            $price = $this->pricing->price($material);
            $sum = $price === null ? null : $this->pricing->sum($price, $line->quantityMilli);
            $total += $sum ?? 0;
            $unpriced += $sum === null ? 1 : 0;
            $rows[] = new MaterialRow($line, $material, $price, $sum);
        }

        return new MaterialEstimate($rows, $total, $unpriced);
    }
}
