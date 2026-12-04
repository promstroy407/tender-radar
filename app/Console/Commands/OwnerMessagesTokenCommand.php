<?php

declare(strict_types=1);

namespace App\Console\Commands;

/**
 * Создаёт OWNER_MESSAGES_TOKEN — ключ, с которым Claude ставит владельцу сообщения
 * и напоминания на /api/owner-messages.
 */
class OwnerMessagesTokenCommand extends IssueApiTokenCommand
{
    public const KEY = 'OWNER_MESSAGES_TOKEN';

    protected $signature = 'owner-messages:token {--force : заменить уже заданный токен (Claude не сможет писать вам, пока не впишете новый)}';

    protected $description = 'Сообщения владельцу от Claude: создать токен OWNER_MESSAGES_TOKEN в .env и прислать его владельцу в Telegram';

    protected function key(): string
    {
        return self::KEY;
    }

    protected function instruction(): string
    {
        return 'Токен для сообщений от Claude: добавьте его в Claude как сетевой секрет среды (сайт tender.es12.ru, заголовок Authorization, Bearer).';
    }
}
