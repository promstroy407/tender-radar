<?php

declare(strict_types=1);

namespace App\Console\Commands;

/**
 * Создаёт LEADS_API_TOKEN — ключ, с которым сайт es12.ru присылает заявки на /api/leads.
 */
class LeadsTokenCommand extends IssueApiTokenCommand
{
    public const KEY = 'LEADS_API_TOKEN';

    protected $signature = 'leads:token {--force : заменить уже заданный токен (сайт перестанет отправлять заявки, пока не впишете новый)}';

    protected $description = 'Заявки с сайта: создать токен LEADS_API_TOKEN в .env и прислать его владельцу в Telegram';

    protected function key(): string
    {
        return self::KEY;
    }

    protected function instruction(): string
    {
        return 'Токен для заявок с сайта: впишите его в .env сайта es12.ru (TENDER_RADAR_LEADS_TOKEN).';
    }
}
