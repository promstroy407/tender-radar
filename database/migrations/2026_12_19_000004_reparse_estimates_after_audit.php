<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Однократно при выкладке: перечитать сметы после сверки 19.12.2026
 * (материалы с расчётом цены «324,84 = [2 954,52 / 1,22 / 7,62]», клеммы СМК).
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('estimates:reparse');
    }

    public function down(): void {}
};
