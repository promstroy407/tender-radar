<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Трасса группы, проведённая вручную (владелец 06.12.2026): ломаная на плане этажа.
 * Есть — длина кабеля считается по ней, нет — программа ведёт трассу сама.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_routes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('design_floor_id')->constrained('design_floors')->cascadeOnDelete();
            $table->unsignedSmallInteger('group_no');
            // Точки ломаной [[x, y], …] в пикселях картинки плана, от щита (стояка) до последнего устройства.
            $table->json('points');
            $table->timestamps();

            $table->unique(['design_floor_id', 'group_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_routes');
    }
};
