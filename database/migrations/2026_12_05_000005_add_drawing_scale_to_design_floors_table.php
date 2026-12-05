<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Масштаб чертежа без участия владельца (05.12.2026: «размер на проекте и так указан»).
 * PDF из CAD — в натуральную величину листа, планы домов — 1:100: миллиметры в пикселе
 * считаются из масштаба и разрешения, с которым страница превращена в картинку.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('design_floors', function (Blueprint $table): void {
            // Знаменатель масштаба чертежа: 100 — это 1:100.
            $table->unsignedSmallInteger('drawing_scale')->nullable();
            // Сколько точек на дюйм было при превращении страницы PDF в картинку.
            $table->unsignedSmallInteger('image_dpi')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('design_floors', function (Blueprint $table): void {
            $table->dropColumn(['drawing_scale', 'image_dpi']);
        });
    }
};
