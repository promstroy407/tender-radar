<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Enums\MaterialStore;
use App\Models\Material;
use App\Models\MaterialOffer;
use Illuminate\Database\ConnectionInterface;

/** Правка материала и его ссылок на магазины. */
class MaterialCatalog
{
    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * @param  array{name: string, unit: string, manual_price_kopecks: int|null}  $attributes
     * @param  array<string, array{url: string, pack_milli: int}>  $offers  ключ — MaterialStore
     */
    public function update(Material $material, array $attributes, array $offers): void
    {
        $this->db->transaction(function () use ($material, $attributes, $offers): void {
            $material->update($attributes);
            foreach ($offers as $storeValue => $data) {
                $store = MaterialStore::from($storeValue);
                $offer = $material->offers()->where('store', $store->value)->first();
                if ($data['url'] === '') {
                    $offer?->delete();

                    continue;
                }
                if ($offer === null) {
                    $offer = new MaterialOffer(['material_id' => $material->id, 'store' => $store]);
                }
                // Новая ссылка — другой товар: старая цена к нему не относится.
                if ($offer->exists && $offer->url !== $data['url']) {
                    $offer->forceFill(['price_kopecks' => null, 'priced_at' => null, 'checked_at' => null, 'error' => null]);
                }
                $offer->fill(['url' => $data['url'], 'pack_milli' => $data['pack_milli']])->save();
            }
        });
    }
}
