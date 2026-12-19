<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Контакты победителя, найденные на его сайте (владелец 19.12.2026): ВК, Telegram,
 * WhatsApp, телефон с сайта и страница с формой заявки. Пишет в них Claude — только
 * когда владелец на месте; сервер сам туда не пишет.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('site_url', 255)->nullable();
            $table->string('vk_url', 255)->nullable();
            $table->string('telegram_url', 255)->nullable();
            $table->string('whatsapp_phone', 15)->nullable();
            $table->string('site_phone', 30)->nullable();
            $table->string('form_url', 500)->nullable();
            $table->timestamp('contacts_checked_at')->nullable();
            $table->string('contacts_error', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['site_url', 'vk_url', 'telegram_url', 'whatsapp_phone', 'site_phone', 'form_url', 'contacts_checked_at', 'contacts_error']);
        });
    }
};
