<?php

declare(strict_types=1);

use Database\Seeders\PriceItemSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «Строительно-монтажная клемма СМК» — не датчик СМК (закупка 3579).
 * Меняем, только если владелец не правил слова; сметы перечитает следующая миграция.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('price_items')->where('name', 'Монтаж датчика движения или открытия')
            ->where('keywords', PriceItemSeeder::SECURITY_SENSOR_KEYWORDS_1812)
            ->update(['keywords' => PriceItemSeeder::SECURITY_SENSOR_KEYWORDS, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('price_items')->where('name', 'Монтаж датчика движения или открытия')
            ->where('keywords', PriceItemSeeder::SECURITY_SENSOR_KEYWORDS)
            ->update(['keywords' => PriceItemSeeder::SECURITY_SENSOR_KEYWORDS_1812]);
    }
};
