<?php

declare(strict_types=1);

namespace App\Enums;

enum SettingKey: string
{
    case TelegramBotToken = 'telegram.bot_token';
    case TelegramApiUrl = 'telegram.api_url';
    case TelegramUpdatesMode = 'telegram.updates_mode';
    // Чат владельца для уведомлений о заявках и одноразовый код привязки (/start <код>).
    case TelegramOwnerChatId = 'telegram.owner_chat_id';
    case TelegramLinkCode = 'telegram.link_code';
    case EisToken = 'eis.token';
    // Журнал сбора контрактов из ЕИС: последние запуски по регионам и дням (JSON).
    case EisImportLog = 'eis.import_log';
    case KpSubject = 'kp.subject';
    case KpBody = 'kp.body';
    case KpDailyLimit = 'kp.daily_limit';
    // Ящик для писем победителям (Яндекс) и пароль приложения к нему — вставляются в «Настройки → Почта».
    case MailAddress = 'mail.address';
    case MailPassword = 'mail.password';
    // Автоотправка первого письма победителям: '1' — включена (владелец 19.12.2026).
    case AutoSendEnabled = 'kp.auto_send';
    case NormativesStatus = 'normatives.status';
}
