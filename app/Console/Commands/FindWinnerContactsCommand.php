<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\AutoOfferSelector;
use App\Services\Contacts\CompanyContactsFinder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Найти контакты победителей из отбора автоотправки на их сайтах (ВК, Telegram,
 * WhatsApp, форма заявки). Проверенных за последние 30 дней не трогаем.
 */
class FindWinnerContactsCommand extends Command
{
    protected $signature = 'companies:find-contacts';

    protected $description = 'Найти ВК, мессенджеры и форму заявки на сайтах победителей из отбора';

    public function handle(AutoOfferSelector $selector, CompanyContactsFinder $finder): int
    {
        $since = Carbon::now()->subDays(CompanyContactsFinder::RECHECK_DAYS);
        $checked = 0;
        foreach ($selector->candidates(Carbon::now()) as $contract) {
            $company = $contract->company;
            if ($company instanceof Company && ($company->contacts_checked_at === null || $company->contacts_checked_at->lt($since))) {
                $finder->find($company);
                $checked++;
            }
        }

        $this->info('Проверено сайтов победителей: '.$checked);

        return self::SUCCESS;
    }
}
