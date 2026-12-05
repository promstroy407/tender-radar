<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Последний расчёт калькулятора, куда проект передал объёмы работ, — чтобы
 * со страницы проекта сразу открыть цену. Удалили расчёт — ссылка пропадает.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('design_projects', function (Blueprint $table): void {
            $table->foreignId('estimate_id')->nullable()->after('user_id')->constrained('estimates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('design_projects', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('estimate_id');
        });
    }
};
