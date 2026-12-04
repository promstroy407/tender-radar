<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Сообщения из «почтового ящика» в ветке soobshcheniya: имя файла — ключ от повторного приёма.
        Schema::table('owner_messages', function (Blueprint $table): void {
            $table->string('external_id', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('owner_messages', function (Blueprint $table): void {
            $table->dropUnique(['external_id']);
            $table->dropColumn('external_id');
        });
    }
};
