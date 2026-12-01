<?php

declare(strict_types=1);

use App\Enums\ContractKind;
use App\Models\Contract;
use App\Models\PurchaseNotice;
use App\Services\Eis\HumidificationClassifier;
use Illuminate\Database\Migrations\Migration;

/**
 * Однократная перепроверка по новому отбору (решение 01.12.2026: только системы
 * увлажнения, без бытовых приборов, медицины и сборных поставок). Первый сбор принёс
 * медицину и подарки — убираем то, что не проходит отбор по предмету. Контракты, по
 * которым уже есть сделка, КП или просчёт, не трогаем.
 */
return new class extends Migration
{
    public function up(): void
    {
        $classifier = app(HumidificationClassifier::class);

        PurchaseNotice::query()->each(function (PurchaseNotice $notice) use ($classifier): void {
            if (! $classifier->matchesText($notice->subject, [])) {
                $notice->delete();
            }
        });

        Contract::query()
            ->where('kind', ContractKind::Humidification)
            ->whereDoesntHave('deal')
            ->whereDoesntHave('offer')
            ->whereDoesntHave('estimate')
            ->each(function (Contract $contract) use ($classifier): void {
                if (! $classifier->matchesText($contract->subject, [])) {
                    $contract->delete();
                }
            });
    }

    public function down(): void
    {
        // Удалённое не возвращается: это закупки не по профилю.
    }
};
