<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Партнёры по увлажнению воздуха (19.12.2026): дизайнеры, строители, климатические
 * компании. Контакты фирм хранятся только здесь, на сервере в России.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 255);
            $table->string('kind', 24);
            $table->string('status', 24)->default('new')->index();
            $table->string('city', 100)->nullable();
            $table->string('region', 100)->nullable();
            $table->string('channel', 32)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('site', 500)->nullable();
            $table->string('vk', 255)->nullable();
            $table->string('whatsapp', 255)->nullable();
            $table->string('telegram', 255)->nullable();
            $table->string('max', 255)->nullable();
            $table->string('phone', 255)->nullable();
            // Карточка фирмы в 2ГИС — по ней повторный импорт не создаёт дублей.
            $table->string('source_url', 500)->nullable()->unique();
            $table->timestamp('contacted_at')->nullable();
            $table->date('remind_on')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
