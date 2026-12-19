<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Почта для писем победителям: ящик Яндекса и пароль приложения, вставленные
 * в «Настройки → Почта» (хранятся зашифрованными, на странице не показываются).
 * Решение владельца 19.12.2026: письма уходят с elektrostroymariyel@yandex.ru.
 */
class KpMailSettings
{
    public const MAILER = 'kp';

    public const HOST = 'smtp.yandex.ru';

    public const PORT = 465;

    public const DEFAULT_ADDRESS = 'elektrostroymariyel@yandex.ru';

    public const FROM_NAME = 'Александр Шатунов';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly Config $config,
    ) {}

    public function address(): string
    {
        return $this->settings->get(SettingKey::MailAddress) ?? self::DEFAULT_ADDRESS;
    }

    public function ready(): bool
    {
        return filled($this->settings->get(SettingKey::MailPassword));
    }

    /** Настроить почтовый драйвер «kp» на ящик из настроек. Без пароля — ничего не делает. */
    public function apply(): bool
    {
        $password = $this->settings->get(SettingKey::MailPassword);
        if ($password === null || $password === '') {
            return false;
        }

        $this->config->set('mail.mailers.'.self::MAILER, [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'host' => self::HOST,
            'port' => self::PORT,
            'username' => $this->address(),
            'password' => $password,
            'timeout' => 30,
        ]);
        $this->config->set('mail.from', ['address' => $this->address(), 'name' => self::FROM_NAME]);

        return true;
    }
}
