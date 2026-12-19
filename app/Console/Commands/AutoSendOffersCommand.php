<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\SettingKey;
use App\Models\Company;
use App\Models\User;
use App\Services\AutoOfferSelector;
use App\Services\KpTemplateService;
use App\Services\OfferException;
use App\Services\OfferSender;
use App\Services\OfferService;
use App\Services\OwnerMessages\OwnerMessageService;
use App\Services\SettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Автоотправка первого письма победителям по строгому отбору (страница «Проба автоотправки»).
 * Работает, только когда владелец включил её кнопкой; не больше дневного лимита.
 * Итог — сообщением владельцу в Telegram.
 */
class AutoSendOffersCommand extends Command
{
    protected $signature = 'offers:auto-send';

    protected $description = 'Отправить письма победителям из отбора автоотправки (если включена)';

    public function handle(
        SettingsService $settings,
        AutoOfferSelector $selector,
        OfferSender $sender,
        OfferService $offers,
        KpTemplateService $template,
        OwnerMessageService $owner,
    ): int {
        if ($settings->get(SettingKey::AutoSendEnabled) !== '1') {
            $this->info('Автоотправка выключена.');

            return self::SUCCESS;
        }

        if (! $sender->mailConfigured()) {
            $owner->create('Автоотправка писем победителям не сработала: почта не подключена («Настройки → Почта»).', null, null, null);
            $this->warn('Почта не подключена.');

            return self::SUCCESS;
        }

        $user = User::query()->where('is_admin', true)->orderBy('id')->first();
        if ($user === null) {
            $this->error('Нет администратора — не от чьего имени записать отправку.');

            return self::FAILURE;
        }

        $left = $template->dailyLimit() - $offers->emailsSentToday();
        if ($left <= 0) {
            $this->info('Дневной лимит писем уже исчерпан.');

            return self::SUCCESS;
        }

        $sent = [];
        $errors = [];
        $reachable = 0;
        foreach ($selector->candidates(Carbon::now(), $left) as $contract) {
            try {
                $sender->sendEmail($contract, $user);
                $sent[] = '• '.$contract->company->name.' — '.$template->render($contract)->subject.$this->channels($contract->company);
                if ($contract->company->vk_url !== null || $contract->company->telegram_url !== null
                    || $contract->company->whatsapp_phone !== null || $contract->company->form_url !== null) {
                    $reachable++;
                }
            } catch (OfferException $e) {
                $errors[] = '• '.$contract->company->name.': '.$e->getMessage();
            }
        }

        if ($sent !== [] || $errors !== []) {
            $text = 'Письма победителям сегодня: '.count($sent).'.';
            if ($sent !== []) {
                $text .= "\n".implode("\n", $sent);
            }
            if ($reachable > 0) {
                $text .= "\n\nЕщё можно написать в ВК, мессенджер или форму на сайте: ".$reachable.' из '.count($sent)
                    .'. Скажите в чате Claude «пиши» — напишу, пока вы за компьютером.';
            }
            if ($errors !== []) {
                $text .= "\n\nНе ушли:\n".implode("\n", $errors);
            }
            $owner->create($text, null, null, null);
        }

        $this->info('Отправлено: '.count($sent).', ошибок: '.count($errors));

        return self::SUCCESS;
    }

    /** « (ВК, WhatsApp, форма)» — где ещё есть победитель, по его сайту. */
    private function channels(Company $company): string
    {
        $found = array_keys(array_filter([
            'ВК' => $company->vk_url !== null,
            'Telegram' => $company->telegram_url !== null,
            'WhatsApp' => $company->whatsapp_phone !== null,
            'форма на сайте' => $company->form_url !== null,
        ]));

        return $found === [] ? '' : ' ('.implode(', ', $found).')';
    }
}
