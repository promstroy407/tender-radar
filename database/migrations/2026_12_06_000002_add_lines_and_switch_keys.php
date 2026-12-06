<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

/**
 * Трассы задают группы (владелец 06.12.2026): у группы на этаже может быть
 * несколько нарисованных линий (ветки от светильника к светильнику), а у
 * светильника — клавиша двухклавишного выключателя (1 — «а», 2 — «б»).
 * Колонку points не трогаем: в ней остаётся первая линия, данные не теряются.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('design_routes', function (Blueprint $table): void {
            // Линии [[[x, y], …], …] в пикселях плана.
            $table->json('lines')->nullable();
        });
        DB::table('design_routes')->orderBy('id')->each(function (stdClass $row): void {
            DB::table('design_routes')->where('id', $row->id)->update(['lines' => '['.$row->points.']']);
        });

        Schema::table('design_devices', function (Blueprint $table): void {
            $table->unsignedTinyInteger('key_no')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('design_devices', function (Blueprint $table): void {
            $table->dropColumn('key_no');
        });
        Schema::table('design_routes', function (Blueprint $table): void {
            $table->dropColumn('lines');
        });
    }
};
