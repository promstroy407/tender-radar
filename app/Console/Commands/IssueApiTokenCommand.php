<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\EnvFileWriter;
use App\Services\Telegram\OwnerChatService;
use App\Services\Telegram\TelegramApiException;
use App\Services\Telegram\TelegramBotClient;
use App\Services\Telegram\TelegramConfigException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Container\Container;
use RuntimeException;

/**
 * Общее для команд, которые создают токен API: значение пишется в .env сервера и
 * отправляется владельцу ботом в Telegram (из веб-консоли сервера текст не скопировать).
 * Если чат владельца не привязан — показывается в консоли. В репозиторий значение не попадает.
 */
abstract class IssueApiTokenCommand extends Command
{
    /** Имя переменной в .env. */
    abstract protected function key(): string;

    /** Первое сообщение владельцу: что за токен и куда его вписать. */
    abstract protected function instruction(): string;

    public function handle(EnvFileWriter $env, OwnerChatService $owner, Container $container): int
    {
        $key = $this->key();

        try {
            if ($env->has($key) && ! $this->option('force')) {
                $this->line('Токен уже задан. Показать его снова нельзя. Создать новый: '.$this->getName().' --force');

                return self::SUCCESS;
            }

            $token = $env->randomSecret();
            $env->put($key, $token);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // На сервере настройки закэшированы (optimize при выкладке) — пересобираем кэш.
        // Он собирается в этом же процессе: новое значение должно победить старое
        // из окружения контейнера, иначе при замене токена в кэш попал бы прежний.
        if ($this->laravel->configurationIsCached()) {
            putenv($key.'='.$token);
            $_ENV[$key] = $token;
            $_SERVER[$key] = $token;
            $this->callSilently('config:cache');
        }

        $chatId = $owner->chatId();

        if ($chatId === null) {
            $this->newLine();
            $this->line('Чат для уведомлений не привязан — токен показывается здесь (один раз):');
            $this->newLine();
            $this->line($token);
            $this->newLine();
            $this->line($this->instruction().' Никому не пересылайте.');

            return self::SUCCESS;
        }

        try {
            $bot = $container->make(TelegramBotClient::class);
            $bot->call('sendMessage', [
                'chat_id' => $chatId,
                'text' => $this->instruction()." Токен ({$key}) — следующим сообщением.\n"
                    ."Скопируйте его, затем удалите оба сообщения.\n"
                    .'Никому не пересылайте и не вставляйте в чаты.',
            ]);
            $bot->call('sendMessage', ['chat_id' => $chatId, 'text' => $token]);
        } catch (TelegramApiException|TelegramConfigException $e) {
            $this->error('Токен записан в .env, но в Telegram не отправлен: '.$e->getMessage());
            $this->line('Запустите команду ещё раз с --force, когда бот будет на связи.');

            return self::FAILURE;
        }

        $this->line('Готово: токен записан в .env сервера и отправлен вам в Telegram.');

        return self::SUCCESS;
    }
}
