<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Services\OwnerMessages\OwnerMessageService;
use App\Services\Telegram\OwnerChatService;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Support\Str;

/**
 * Вход без пароля (владелец 19.12.2026): бот присылает в Telegram владельца одноразовую
 * ссылку на 10 минут. Ссылку получает только привязанный чат владельца, входит она
 * под первым администратором. В кэше лежит только хеш ссылки.
 */
class TelegramLoginService
{
    public const TTL_SECONDS = 600;

    private const CACHE_PREFIX = 'telegram-login:';

    public function __construct(
        private readonly OwnerChatService $owner,
        private readonly OwnerMessageService $messages,
        private readonly Cache $cache,
        private readonly UrlGenerator $url,
    ) {}

    public function available(): bool
    {
        return $this->owner->chatId() !== null && $this->admin() !== null;
    }

    /** Отправить ссылку владельцу. false — Telegram владельца не привязан. */
    public function send(): bool
    {
        $admin = $this->admin();
        if ($this->owner->chatId() === null || $admin === null) {
            return false;
        }

        $token = Str::random(48);
        $this->cache->put(self::CACHE_PREFIX.hash('sha256', $token), $admin->id, self::TTL_SECONDS);
        $this->messages->create(
            "Вход в Тендер-Радар — ссылка действует 10 минут и один раз:\n".$this->url->route('login.telegram', ['token' => $token])
            ."\nЕсли вход просили не вы — просто не открывайте её.",
            null, null, null,
        );

        return true;
    }

    /** Пользователь по ссылке; ссылка после этого больше не действует. */
    public function consume(string $token): ?User
    {
        // Redis отдаёт числа строкой («1»), массив в тестах — числом: принимаем оба.
        $id = $this->cache->pull(self::CACHE_PREFIX.hash('sha256', $token));

        return (is_int($id) || (is_string($id) && ctype_digit($id))) ? User::query()->find((int) $id) : null;
    }

    private function admin(): ?User
    {
        return User::query()->where('is_admin', true)->orderBy('id')->first();
    }
}
