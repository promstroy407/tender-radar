<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\PurchaseNoticeSearch;
use App\Enums\NoticeStatus;
use App\Models\PurchaseNotice;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Закупки»: извещения по увлажнению воздуха. Открытые — по сроку подачи, ближайший сверху;
 * завершённые — последние сверху и видны 30 дней после срока (решение 30.11.2026).
 */
class PurchaseNoticeService
{
    /** Сколько дней после окончания приёма заявок закупка остаётся в списке. */
    public const KEEP_DAYS = 30;

    public function __construct(
        private readonly HumidificationTypeQuery $humidificationTypes,
    ) {}

    /**
     * @return LengthAwarePaginator<int, PurchaseNotice>
     */
    public function search(PurchaseNoticeSearch $search, CarbonInterface $now): LengthAwarePaginator
    {
        $query = $this->query($search, $now)->with(['region', 'contract.company']);

        if ($search->status === NoticeStatus::Open) {
            // Без срока — в конце: о них меньше всего известно.
            $query->orderByRaw('submission_ends_at is null')->orderBy('submission_ends_at');
        } else {
            $query->orderByDesc('submission_ends_at');
        }

        return $query->orderByDesc('id')->paginate($search->perPage);
    }

    /**
     * Сколько закупок в каждой вкладке — для подписей.
     *
     * @return array<string, int> статус => количество
     */
    public function counts(PurchaseNoticeSearch $search, CarbonInterface $now): array
    {
        $result = [];
        foreach (NoticeStatus::cases() as $status) {
            $result[$status->value] = $this->query($search->withStatus($status), $now)->count();
        }

        return $result;
    }

    /**
     * Убрать закупки, приём заявок по которым закончился больше KEEP_DAYS дней назад
     * (без срока — по дате публикации). Возвращает, сколько удалено.
     */
    public function pruneStale(CarbonInterface $now): int
    {
        $border = $now->copy()->startOfDay()->subDays(self::KEEP_DAYS);

        return PurchaseNotice::query()
            ->where(fn (Builder $q): Builder => $q->where('submission_ends_at', '<', $border)
                ->orWhere(fn (Builder $none): Builder => $none->whereNull('submission_ends_at')->where('published_at', '<', $border)))
            ->delete();
    }

    /**
     * @return Builder<PurchaseNotice>
     */
    private function query(PurchaseNoticeSearch $search, CarbonInterface $now): Builder
    {
        $query = PurchaseNotice::query();

        if ($search->status === NoticeStatus::Open) {
            $query->where(fn (Builder $q): Builder => $q->whereNull('submission_ends_at')->orWhere('submission_ends_at', '>=', $now));
        } else {
            $query->where('submission_ends_at', '<', $now);
        }

        if ($search->humidificationType !== null) {
            $this->humidificationTypes->apply($query, $search->humidificationType);
        }

        if ($search->regionCode !== null) {
            $query->where('region_code', $search->regionCode);
        }

        return $query;
    }
}
