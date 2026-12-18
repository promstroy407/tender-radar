<?php

declare(strict_types=1);

use Database\Seeders\PriceItemSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Нормы ГЭСН, сверенные 18.12.2026 по сметам заказчиков (PriceItemSeeder::GESN_FIXES):
 * протяжка провода в трубе — «затягивание провода» 08-02-412-02, кабель в коробе —
 * «провод в коробах» 08-02-399-01, гофротруба — 08-02-409-09.
 * Нормы, которые владелец выбрал сам, не трогаем.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (PriceItemSeeder::GESN_FIXES as $name => [$old, $new]) {
            DB::table('price_items')->where('name', $name)->where('gesn_code', $old)
                ->update(['gesn_code' => $new, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (PriceItemSeeder::GESN_FIXES as $name => [$old, $new]) {
            DB::table('price_items')->where('name', $name)->where('gesn_code', $new)
                ->update(['gesn_code' => $old]);
        }
    }
};
