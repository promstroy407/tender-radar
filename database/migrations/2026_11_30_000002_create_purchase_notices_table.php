<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Извещения о закупках по увлажнению воздуха (решение 30.11.2026): победителя ещё нет,
 * заявки принимаются до срока подачи. Ссылка на ЕИС и победитель вычисляются по номеру.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_notices', function (Blueprint $table): void {
            $table->id();
            $table->string('law', 8);
            // Номер извещения; у заключённого контракта он же — notification_number.
            $table->string('purchase_number', 32);
            // Редакция извещения: более старая не затирает свежую при повторном сборе.
            $table->unsignedSmallInteger('version_number')->default(1);
            $table->string('region_code', 2);
            $table->string('placing_way', 160)->nullable();
            $table->text('subject');
            $table->string('customer_name');
            $table->string('customer_inn', 12)->nullable();
            // НМЦК; бывает не указана (закупка с неизвестным объёмом).
            $table->unsignedBigInteger('max_price_kopecks')->nullable();
            $table->timestampTz('published_at');
            $table->timestampTz('submission_ends_at')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->text('delivery_place')->nullable();
            $table->timestamps();

            $table->unique(['law', 'purchase_number']);
            $table->foreign('region_code')->references('code')->on('regions')->restrictOnDelete();
            $table->index('submission_ends_at');
            $table->index('published_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_notices');
    }
};
