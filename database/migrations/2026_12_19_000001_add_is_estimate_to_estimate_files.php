<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Файл — смета с шифрами расценок (колонка «Шифр» / «Обоснование»), даже если её итоги
 * не распознаны. Нужен, чтобы не считать одни объёмы дважды: смета, её ведомость
 * объёмов и проект описывают одно и то же.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('estimate_files', function (Blueprint $table): void {
            $table->boolean('is_estimate')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('estimate_files', function (Blueprint $table): void {
            $table->dropColumn('is_estimate');
        });
    }
};
