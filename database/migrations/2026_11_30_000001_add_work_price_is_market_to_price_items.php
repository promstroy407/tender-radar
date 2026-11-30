<?php

declare(strict_types=1);

use App\Models\PriceItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Решение заказчика 30.11.2026: рыночная цена не снижает цену ниже нормы ГЭСН —
 * берётся большее из нормы и рынка. Для этого надо отличать цену, вписанную вручную
 * (она главнее всего), от записанной из рынка (с ней сравнивается норма).
 * Записанной из рынка считаем ту, что совпадает с максимумом источников.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_items', function (Blueprint $table): void {
            $table->boolean('work_price_is_market')->default(false);
        });

        foreach (PriceItem::query()->whereNotNull('market_sources')->whereNotNull('work_price_kopecks')->get() as $item) {
            /** @var PriceItem $item */
            if ($item->work_price_kopecks === $item->marketPriceKopecks()) {
                $item->forceFill(['work_price_is_market' => true])->save();
            }
        }
    }

    public function down(): void
    {
        Schema::table('price_items', function (Blueprint $table): void {
            $table->dropColumn('work_price_is_market');
        });
    }
};
