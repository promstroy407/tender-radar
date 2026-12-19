<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\SettingKey;
use App\Http\Requests\MailSettingsRequest;
use App\Services\KpMailSettings;
use App\Services\OfferException;
use App\Services\OfferSender;
use App\Services\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * «Настройки → Почта»: ящик Яндекса и пароль приложения для писем победителям.
 * Пароль хранится зашифрованным и обратно не показывается.
 */
class MailSettingsController extends Controller
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly KpMailSettings $kpMail,
        private readonly OfferSender $sender,
    ) {}

    public function edit(): View
    {
        return view('settings.mail', [
            'address' => $this->kpMail->address(),
            'passwordSet' => $this->kpMail->ready(),
        ]);
    }

    public function update(MailSettingsRequest $request): RedirectResponse
    {
        $this->settings->put(SettingKey::MailAddress, $request->address());
        $this->settings->applyInput(SettingKey::MailPassword, $request->password(), $request->boolean('clear_password'));

        return redirect()->route('settings.mail')->with('status', 'Почта сохранена. Нажмите «Проверить» — придёт письмо на этот же ящик.');
    }

    public function test(): RedirectResponse
    {
        try {
            $this->sender->sendTest();
        } catch (OfferException $e) {
            return redirect()->route('settings.mail')->with('error', $e->getMessage());
        }

        return redirect()->route('settings.mail')->with('status', 'Проверочное письмо отправлено на '.$this->kpMail->address().'. Если оно пришло — почта работает.');
    }
}
