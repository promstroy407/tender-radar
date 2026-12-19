<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Однократно при выкладке: перечитать сметы, чтобы отметить файлы-сметы (is_estimate).
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('estimates:reparse');
    }

    public function down(): void {}
};
