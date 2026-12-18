<?php

declare(strict_types=1);

use Database\Seeders\PriceItemSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ключевые слова после сверки просчётов 18.12.2026 (см. PriceItemSeeder::KEYWORD_FIXES).
 * Меняем только те, что владелец не правил вручную. Позиции смет сопоставит заново
 * перечитка (следующая миграция).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (PriceItemSeeder::KEYWORD_FIXES as $name => [$constant, $old]) {
            DB::table('price_items')->where('name', $name)->where('keywords', $old)
                ->update(['keywords' => constant(PriceItemSeeder::class.'::'.$constant), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (PriceItemSeeder::KEYWORD_FIXES as $name => [$constant, $old]) {
            DB::table('price_items')->where('name', $name)->where('keywords', constant(PriceItemSeeder::class.'::'.$constant))
                ->update(['keywords' => $old]);
        }
    }
};
