<?php

declare(strict_types=1);

use App\Enums\SettingKey;
use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * Дневной лимит писем победителям — 10 (владелец 19.12.2026, перед включением автоотправки).
 * Меняем только прежнее значение по умолчанию (30) или пустое — своё владелец мог вписать сам.
 */
return new class extends Migration
{
    public function up(): void
    {
        $current = Setting::query()->find(SettingKey::KpDailyLimit->value)?->value;
        if ($current === null || $current === '30') {
            Setting::query()->updateOrCreate(['key' => SettingKey::KpDailyLimit->value], ['value' => '10']);
        }
    }

    public function down(): void {}
};
