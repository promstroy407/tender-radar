<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\SettingKey;
use App\Models\Contract;
use App\Services\AutoOfferSelector;
use App\Services\Estimates\EstimateCalculator;
use App\Services\KpTemplateService;
use App\Services\MoneyFormatter;
use App\Services\OfferSender;
use App\Services\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;

/**
 * Автоотправка: кому уйдёт письмо по строгому отбору. Сама страница ничего не отправляет;
 * письма шлёт команда offers:auto-send по будням утром, если автоотправка включена.
 */
class AutoOfferController extends Controller
{
    public function __construct(
        private readonly AutoOfferSelector $selector,
        private readonly KpTemplateService $template,
        private readonly MoneyFormatter $money,
        private readonly EstimateCalculator $calculator,
        private readonly SettingsService $settings,
        private readonly OfferSender $sender,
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
            'enabled' => $this->settings->get(SettingKey::AutoSendEnabled) === '1',
            'mailReady' => $this->sender->mailConfigured(),
        ]);
    }

    public function enable(): RedirectResponse
    {
        if (! $this->sender->mailConfigured()) {
            return redirect()->route('auto-offers')->with('error', 'Сначала подключите почту: «Настройки → Почта».');
        }
        $this->settings->put(SettingKey::AutoSendEnabled, '1');

        return redirect()->route('auto-offers')->with('status', 'Автоотправка включена: письма уйдут в ближайший будний день в 9:37.');
    }

    public function disable(): RedirectResponse
    {
        $this->settings->put(SettingKey::AutoSendEnabled, '0');

        return redirect()->route('auto-offers')->with('status', 'Автоотправка выключена.');
    }
}
