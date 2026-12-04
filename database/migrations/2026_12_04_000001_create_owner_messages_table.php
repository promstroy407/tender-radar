<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Сообщения и напоминания владельцу в Telegram (ставит Claude по его просьбе).
        // Отправку делает сервер по расписанию — компьютер владельца не нужен.
        Schema::create('owner_messages', function (Blueprint $table): void {
            $table->id();
            $table->text('text')->nullable();
            // Вложение лежит на диске local до отправки, потом удаляется.
            $table->string('file_path', 255)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->timestamp('send_at');
            $table->timestamp('sent_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->index(['sent_at', 'send_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_messages');
    }
};
