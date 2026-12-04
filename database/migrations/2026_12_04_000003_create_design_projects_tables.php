<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Раздел «Проект»: объект, его этажи (планы) и расставленное оборудование.
        Schema::create('design_projects', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 255);
            $table->string('customer', 255)->nullable();
            $table->string('object_type', 16);
            $table->string('mounting', 16);
            $table->string('stove', 16);
            $table->unsignedSmallInteger('phases');
            // Разрешённая мощность по договору с сетевой организацией, Вт.
            $table->unsignedInteger('allowed_power_w');
            // Слаботочка в расчёте — по желанию заказчика.
            $table->boolean('low_current')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('design_floors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('design_project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('position');
            // Картинка плана на диске local; PDF при загрузке переводится в PNG.
            $table->string('image_path', 255);
            $table->unsignedInteger('image_width');
            $table->unsignedInteger('image_height');
            // Масштаб: отрезок в пикселях картинки и его длина в мм. Мм на пиксель — вычисляется.
            $table->unsignedInteger('scale_px')->nullable();
            $table->unsignedInteger('scale_mm')->nullable();
            $table->timestamps();
        });

        Schema::create('design_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('design_floor_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24);
            // Координаты — пиксели картинки плана.
            $table->unsignedInteger('x');
            $table->unsignedInteger('y');
            $table->unsignedSmallInteger('group_no')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_devices');
        Schema::dropIfExists('design_floors');
        Schema::dropIfExists('design_projects');
    }
};
