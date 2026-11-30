<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\HumidificationType;
use App\Enums\NoticeStatus;
use App\Http\Requests\PurchaseNoticeIndexRequest;
use App\Models\PurchaseNotice;
use App\Models\Region;
use App\Services\EisLinkBuilder;
use App\Services\MoneyFormatter;
use App\Services\PurchaseNoticeService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * «Закупки»: новые закупки по увлажнению воздуха по всей России — заявки ещё принимаются.
 */
class PurchaseNoticeController extends Controller
{
    public function __construct(
        private readonly PurchaseNoticeService $notices,
        private readonly EisLinkBuilder $eisLinks,
        private readonly MoneyFormatter $money,
    ) {}

    public function index(PurchaseNoticeIndexRequest $request): View
    {
        $search = $request->toSearch();
        $now = Carbon::now();

        return view('purchases.index', [
            'notices' => $this->notices->search($search, $now)->withQueryString(),
            'counts' => $this->notices->counts($search, $now),
            'statuses' => NoticeStatus::cases(),
            'status' => $search->status,
            'humidificationType' => $search->humidificationType,
            'humidificationTypes' => HumidificationType::cases(),
            'region' => $search->regionCode,
            'regions' => Region::query()->whereIn('code', PurchaseNotice::query()->select('region_code'))->orderBy('name')->get(),
            'now' => $now,
            'eisLinks' => $this->eisLinks,
            'money' => $this->money,
        ]);
    }
}
