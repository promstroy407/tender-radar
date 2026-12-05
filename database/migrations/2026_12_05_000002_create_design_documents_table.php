<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PDF проекта целиком (владелец 05.12): загрузили один раз, выбираете страницу —
 * из неё делается этаж. Миниатюры страниц лежат рядом с файлом на диске local.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('design_project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 255);
            $table->string('path', 255);
            $table->unsignedSmallInteger('pages');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_documents');
    }
};
