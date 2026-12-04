<?php

declare(strict_types=1);

namespace App\Services\OwnerMessages;

use App\Models\OwnerMessage;
use App\Services\Telegram\OwnerChatMissingException;
use App\Services\Telegram\OwnerMessageSender;
use App\Services\Telegram\TelegramApiException;
use App\Services\Telegram\TelegramConfigException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Сообщения и напоминания владельцу: постановка, отмена, отправка в срок.
 * Отправку забирает одна сторона: строку «захватывает» атомарный UPDATE, поэтому
 * задача из очереди и ежеминутная команда не пришлют сообщение дважды.
 */
class OwnerMessageService
{
    public const DIR = 'owner-messages';

    public function __construct(
        private readonly FilesystemFactory $storage,
        private readonly Container $container,
        private readonly LoggerInterface $log,
    ) {}

    public function create(?string $text, ?UploadedFile $file, ?string $fileName, ?Carbon $sendAt): OwnerMessage
    {
        $path = null;
        $name = null;
        if ($file !== null) {
            $name = $fileName ?? $file->getClientOriginalName();
            $ext = Str::lower($file->getClientOriginalExtension());
            $path = $file->storeAs(self::DIR, Str::uuid()->toString().($ext !== '' ? '.'.$ext : ''), 'local');
        }

        return OwnerMessage::query()->create([
            'text' => $text,
            'file_path' => $path !== false ? $path : null,
            'file_name' => $name,
            'send_at' => $sendAt ?? Carbon::now(),
        ]);
    }

    /**
     * Сообщение из «почтового ящика»: файл уже лежит на сервере, копируем его к себе.
     * $sourcePath — абсолютный путь к вложению в ящике.
     */
    public function createFromInbox(string $externalId, ?string $text, ?string $sourcePath, ?string $fileName, ?Carbon $sendAt): OwnerMessage
    {
        $path = null;
        if ($sourcePath !== null) {
            $ext = Str::lower(pathinfo($sourcePath, PATHINFO_EXTENSION));
            $path = self::DIR.'/'.Str::uuid()->toString().($ext !== '' ? '.'.$ext : '');
            $stream = fopen($sourcePath, 'rb');
            if ($stream === false) {
                throw new RuntimeException('Не удалось открыть вложение '.basename($sourcePath));
            }
            $saved = $this->disk()->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (! $saved) {
                throw new RuntimeException('Не удалось сохранить вложение '.basename($sourcePath));
            }
        }

        return OwnerMessage::query()->create([
            'text' => $text,
            'file_path' => $path,
            'file_name' => $sourcePath !== null ? ($fileName ?? basename($sourcePath)) : null,
            'send_at' => $sendAt ?? Carbon::now(),
            'external_id' => $externalId,
        ]);
    }

    /** Непринятое сообщение из ящика: запись с причиной, чтобы не разбирать файл снова. */
    public function rejectFromInbox(string $externalId, string $error, bool $warn = true): void
    {
        $message = OwnerMessage::query()->create([
            'text' => null,
            'send_at' => Carbon::now(),
            'external_id' => $externalId,
        ]);
        $message->forceFill(['attempts' => OwnerMessage::MAX_ATTEMPTS, 'last_error' => Str::limit($error, 490)])->save();
        if ($warn) {
            $this->log->warning('Сообщение из ящика не принято: '.$error, ['external_id' => $externalId]);
        }
    }

    /**
     * Отмена из ящика: запись остаётся с пометкой — иначе тот же файл ящика
     * при следующем разборе принялся бы снова.
     */
    public function cancelByExternalId(string $externalId): bool
    {
        $message = OwnerMessage::query()->where('external_id', $externalId)->first();
        if ($message === null || $message->isSent()) {
            return false;
        }

        $this->deleteFile($message);
        $message->forceFill([
            'file_path' => null,
            'attempts' => OwnerMessage::MAX_ATTEMPTS,
            'last_error' => 'Отменено.',
        ])->save();

        return true;
    }

    /**
     * @return Collection<int, OwnerMessage>
     */
    public function pending(): Collection
    {
        return OwnerMessage::query()->pending()->orderBy('send_at')->orderBy('id')->get();
    }

    /** Отмена ещё не отправленного; отправленное не трогаем. */
    public function cancel(OwnerMessage $message): bool
    {
        if ($message->isSent()) {
            return false;
        }

        $this->deleteFile($message);
        $message->delete();

        return true;
    }

    /**
     * @return list<int>
     */
    public function dueIds(): array
    {
        $ids = OwnerMessage::query()->pending()->where('send_at', '<=', Carbon::now())
            ->orderBy('send_at')->pluck('id')->all();

        return array_values(array_map(fn (mixed $id): int => (int) $id, $ids));
    }

    /** true — отправлено сейчас; false — не срок, уже отправлено или ошибка (записана). */
    public function deliver(int $id): bool
    {
        $now = Carbon::now();
        $claimed = OwnerMessage::query()->whereKey($id)->pending()->where('send_at', '<=', $now)
            ->update(['sent_at' => $now, 'updated_at' => $now]);

        if ($claimed !== 1) {
            return false;
        }

        $message = OwnerMessage::query()->findOrFail($id);

        try {
            $path = $message->file_path !== null ? $this->disk()->path($message->file_path) : null;
            // Клиент бота создаётся здесь: ошибка настроек станет записью, а не падением.
            $this->container->make(OwnerMessageSender::class)->send($message->text, $path, $message->file_name);
        } catch (TelegramApiException|TelegramConfigException|OwnerChatMissingException $e) {
            $message->forceFill([
                'sent_at' => null,
                'attempts' => $message->attempts + 1,
                'last_error' => Str::limit($e->getMessage(), 490),
            ])->save();
            $this->log->warning('Сообщение владельцу не отправлено: '.$e->getMessage(), ['owner_message_id' => $id]);

            return false;
        }

        $this->deleteFile($message);
        $message->forceFill(['file_path' => null, 'last_error' => null])->save();

        return true;
    }

    private function deleteFile(OwnerMessage $message): void
    {
        if ($message->file_path !== null) {
            $this->disk()->delete($message->file_path);
        }
    }

    private function disk(): Filesystem
    {
        return $this->storage->disk('local');
    }
}
