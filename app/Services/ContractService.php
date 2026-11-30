<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\ContractSearch;
use App\Enums\ContractFilter;
use App\Enums\ContractKind;
use App\Enums\HumidificationType;
use App\Models\Contract;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ContractService
{
    /**
     * Список контрактов для главного экрана: новые сверху, горячие — с фильтром «Горячие».
     * Для пользователя ещё не открытые им — выше открытых.
     *
     * @return LengthAwarePaginator<int, Contract>
     */
    public function search(ContractSearch $search): LengthAwarePaginator
    {
        $query = $this->query($search)->with(['company', 'region']);

        if ($search->viewerId !== null) {
            $viewer = $search->viewerId;
            $query->withExists(['viewers as viewed' => fn (Builder $users): Builder => $users->whereKey($viewer)])
                ->orderBy('viewed');
        }

        return $query
            ->orderByDesc('signed_at')
            ->orderByDesc('id')
            ->paginate($search->perPage);
    }

    /**
     * Сколько контрактов под каждым быстрым фильтром — для подписей на кнопках.
     *
     * @return array<string, int> значение фильтра => количество
     */
    public function counts(ContractSearch $search): array
    {
        $result = [];
        foreach (ContractFilter::cases() as $filter) {
            $result[$filter->value] = $this->query($search->withFilter($filter))->count();
        }

        return $result;
    }

    /**
     * Свежим считается контракт, заключённый не раньше 30 дней назад (решение заказчика
     * 28.11.2026): по старому победитель всё уже закупил, тратить время незачем.
     */
    public const FRESH_DAYS = 30;

    /**
     * Убрать устаревшие контракты: заключены раньше FRESH_DAYS дней до $today и по ним
     * ничего не делали — ни сделки, ни КП, ни просчёта. Возвращает, сколько удалено.
     */
    public function pruneStale(CarbonInterface $today): int
    {
        return Contract::query()
            ->where('signed_at', '<', $today->copy()->startOfDay()->subDays(self::FRESH_DAYS))
            ->whereDoesntHave('deal')
            ->whereDoesntHave('offer')
            ->whereDoesntHave('estimate')
            ->delete();
    }

    /** Пользователь открыл тендер: в ленте он станет бледнее и уйдёт ниже. */
    public function markViewed(Contract $contract, User $user): void
    {
        $contract->viewers()->syncWithoutDetaching([$user->id => ['viewed_at' => Carbon::now()]]);
    }

    /** Самый свежий контракт — образец для предпросмотра шаблона КП. */
    public function latest(): ?Contract
    {
        return Contract::query()->with(['company', 'region'])
            ->orderByDesc('signed_at')
            ->orderByDesc('id')
            ->first();
    }

    /** Попадает ли контракт в ленту: регион включён и сумма не ниже порога региона. */
    public function isInFeed(Contract $contract): bool
    {
        $region = $contract->region;

        return $contract->kind === ContractKind::Humidification
            || ($region->is_enabled && $contract->amount_kopecks >= $region->min_amount_kopecks);
    }

    /**
     * Тип закупки по увлажнению — по словам предмета, как HumidificationType::detect():
     * обслуживание раньше монтажа, поставка — всё остальное.
     *
     * @param  Builder<Contract>  $query
     */
    private function whereHumidificationType(Builder $query, HumidificationType $type): void
    {
        $service = HumidificationType::SERVICE_WORDS;
        $install = HumidificationType::INSTALL_WORDS;

        if ($type === HumidificationType::Service) {
            $query->where(function (Builder $any) use ($service): void {
                foreach ($service as $word) {
                    $any->orWhere('subject', 'ilike', '%'.$word.'%');
                }
            });

            return;
        }

        foreach ($service as $word) {
            $query->where('subject', 'not ilike', '%'.$word.'%');
        }

        if ($type === HumidificationType::Install) {
            $query->where(function (Builder $any) use ($install): void {
                foreach ($install as $word) {
                    $any->orWhere('subject', 'ilike', '%'.$word.'%');
                }
            });

            return;
        }

        foreach ($install as $word) {
            $query->where('subject', 'not ilike', '%'.$word.'%');
        }
    }

    /**
     * @return Builder<Contract>
     */
    private function query(ContractSearch $search): Builder
    {
        $query = Contract::query()
            ->where(fn (Builder $scope): Builder => $scope
                // Увлажнение — из любого региона и на любую сумму (поставки бывают по 5 тыс. ₽).
                ->where('kind', ContractKind::Humidification)
                ->orWhereHas('region', fn (Builder $region): Builder => $region->where('is_enabled', true)
                    // Порог суммы задаётся для региона в «Настройках».
                    ->whereColumn('contracts.amount_kopecks', '>=', 'regions.min_amount_kopecks')));

        if ($search->regionCodes !== []) {
            $query->whereIn('region_code', $search->regionCodes);
        }

        if ($search->humidificationType !== null) {
            $query->where('kind', ContractKind::Humidification);
            $this->whereHumidificationType($query, $search->humidificationType);
        }

        if ($search->minAmountKopecks !== null) {
            $query->where('amount_kopecks', '>=', $search->minAmountKopecks);
        }

        if ($search->onlyNew) {
            $query->whereDoesntHave('deal');
        }

        if ($search->onlyUnseen && $search->viewerId !== null) {
            $viewer = $search->viewerId;
            $query->whereDoesntHave('viewers', fn (Builder $users): Builder => $users->whereKey($viewer));
        }

        // Дата загрузки в программу — когда контракт пришёл из ЕИС (created_at).
        if ($search->loadedFrom !== null) {
            $query->where('created_at', '>=', $search->loadedFrom->startOfDay());
        }
        if ($search->loadedTo !== null) {
            $query->where('created_at', '<=', $search->loadedTo->endOfDay());
        }

        // Полезная документация загружается в просчёт сама — файлы просчёта и есть признак.
        if ($search->onlyWithDocuments) {
            $query->whereHas('estimate.files');
        }

        match ($search->filter) {
            ContractFilter::All => null,
            ContractFilter::Hot => $query->hot(),
            ContractFilter::Profile => $query->where('kind', ContractKind::Profile),
            ContractFilter::General => $query->where('kind', ContractKind::General),
            ContractFilter::Humidification => $query->where('kind', ContractKind::Humidification),
        };

        return $query;
    }
}
