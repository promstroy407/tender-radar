<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Справочник материалов раздела «Проект» и ссылки на товары в магазинах.
 * Цена за единицу и сумма не хранятся — считаются из цены упаковки и её размера.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table): void {
            $table->id();
            // Код, по которому расчёт проекта находит материал: cable-3x2.5, rcbo-1p-c16…
            $table->string('code', 64)->unique();
            $table->string('name', 255);
            $table->string('unit', 16);
            // Своя цена за единицу — если ни в одном магазине цены нет.
            $table->unsignedBigInteger('manual_price_kopecks')->nullable();
            $table->timestamps();
        });

        Schema::create('material_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
            $table->string('store', 16);
            $table->string('url', 500);
            // Сколько единиц в упаковке, в тысячных: бухта 100 м = 100000, штука = 1000.
            $table->unsignedBigInteger('pack_milli')->default(1000);
            // Цена упаковки, как на сайте, и когда её удалось взять.
            $table->unsignedBigInteger('price_kopecks')->nullable();
            $table->timestamp('priced_at')->nullable();
            // Последняя попытка и её ошибка (пусто — удачно).
            $table->timestamp('checked_at')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamps();

            $table->unique(['material_id', 'store']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_offers');
        Schema::dropIfExists('materials');
    }
};
