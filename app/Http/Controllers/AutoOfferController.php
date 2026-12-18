<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Services\AutoOfferSelector;
use App\Services\Estimates\EstimateCalculator;
use App\Services\KpTemplateService;
use App\Services\MoneyFormatter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * Проба автоотправки: кому ушло бы письмо по строгому отбору. Ничего не отправляет.
 */
class AutoOfferController extends Controller
{
    public function __construct(
        private readonly AutoOfferSelector $selector,
        private readonly KpTemplateService $template,
        private readonly MoneyFormatter $money,
        private readonly EstimateCalculator $calculator,
    ) {}

    public function index(): View
    {
        $contracts = $this->selector->candidates(Carbon::now());

        return view('auto-offers.index', [
            'contracts' => $contracts,
            // Наш просчёт по документации — к ответу победителя цена уже готова.
            'summaries' => $contracts->mapWithKeys(fn (Contract $contract): array => [$contract->id => $contract->estimate !== null
                ? $this->calculator->summarize($contract->estimate, $contract->estimate->lines()->with('priceItem')->get())
                : null]),
            'subjects' => $contracts->mapWithKeys(fn (Contract $contract): array => [$contract->id => $this->template->render($contract)->subject]),
            'dailyLimit' => $this->template->dailyLimit(),
            'freshDays' => AutoOfferSelector::FRESH_DAYS,
            'pauseDays' => AutoOfferSelector::COMPANY_PAUSE_DAYS,
            'money' => $this->money,
        ]);
    }
}
