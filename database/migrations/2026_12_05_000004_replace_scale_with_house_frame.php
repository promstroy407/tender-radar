<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Вместо «масштаба по отрезку» (владельцу было непонятно, 05.12.2026) — рамка вокруг дома
 * на плане и его длина и ширина в мм. Миллиметры в пикселе считаются из рамки, не хранятся.
 * Масштаб прежних этажей переносим в рамку: отрезок становится шириной рамки.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('design_floors', function (Blueprint $table): void {
            // Рамка по наружным стенам дома, в пикселях картинки плана.
            $table->unsignedInteger('frame_x')->nullable();
            $table->unsignedInteger('frame_y')->nullable();
            $table->unsignedInteger('frame_w')->nullable();
            $table->unsignedInteger('frame_h')->nullable();
            // Длина (по горизонтали плана) и ширина дома, мм.
            $table->unsignedInteger('length_mm')->nullable();
            $table->unsignedInteger('width_mm')->nullable();
        });

        DB::table('design_floors')->whereNotNull('scale_px')->whereNotNull('scale_mm')->update([
            'frame_x' => 0,
            'frame_y' => 0,
            'frame_w' => DB::raw('scale_px'),
            'frame_h' => DB::raw('scale_px'),
            'length_mm' => DB::raw('scale_mm'),
            'width_mm' => DB::raw('scale_mm'),
        ]);

        Schema::table('design_floors', function (Blueprint $table): void {
            $table->dropColumn(['scale_px', 'scale_mm']);
        });
    }

    public function down(): void
    {
        Schema::table('design_floors', function (Blueprint $table): void {
            $table->unsignedInteger('scale_px')->nullable();
            $table->unsignedInteger('scale_mm')->nullable();
        });

        DB::table('design_floors')->whereNotNull('frame_w')->update([
            'scale_px' => DB::raw('frame_w'),
            'scale_mm' => DB::raw('length_mm'),
        ]);

        Schema::table('design_floors', function (Blueprint $table): void {
            $table->dropColumn(['frame_x', 'frame_y', 'frame_w', 'frame_h', 'length_mm', 'width_mm']);
        });
    }
};
