<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Комнаты на плане этажа: прямоугольник и тип — по ним собираются розеточные группы. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('design_floor_id')->constrained('design_floors')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->unsignedInteger('x');
            $table->unsignedInteger('y');
            $table->unsignedInteger('w');
            $table->unsignedInteger('h');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_rooms');
    }
};
