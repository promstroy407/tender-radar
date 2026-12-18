<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Однократно при выкладке: перечитать сметы после исправления разбора 18.12.2026
 * (материалы под работой и служебные листы Smeta.RU больше не считаются работами).
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('estimates:reparse');
    }

    public function down(): void {}
};
