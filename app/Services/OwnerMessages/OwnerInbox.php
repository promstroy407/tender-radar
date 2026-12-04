<?php

declare(strict_types=1);

namespace App\Services\OwnerMessages;

use App\Models\OwnerMessage;
use Illuminate\Contracts\Validation\Factory as ValidatorFactory;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\File;
use Illuminate\Support\Carbon;
use JsonException;

/**
 * «Почтовый ящик» сообщений владельцу. Claude кладёт файлы в ветку soobshcheniya
 * репозитория (inbox/<id>.json и вложения inbox/files/…), сервер при каждой проверке
 * обновлений распаковывает её в папку ящика (scripts/server/pull-deploy.sh), а эта служба
 * заносит новое в очередь. Из ящика берутся только данные — ничего не выполняется.
 *
 * Формат <id>.json: {"text": "...", "send_at": "2026-12-05T09:30:00+03:00", "file": "files/a.pdf",
 * "file_name": "Проект.pdf"} или {"cancel": "<id другого сообщения>"}.
 */
class OwnerInbox
{
    /** Файлы старше двух суток не разбираем: их время прошло, а ящик не чистится. */
    public const MAX_AGE_HOURS = 48;

    public function __construct(
        private readonly Filesystem $files,
        private readonly ValidatorFactory $validator,
        private readonly OwnerMessageService $messages,
        private readonly OwnerMessageRules $rules,
        private readonly string $dir,
    ) {}

    /** @return int сколько сообщений принято или отменено */
    public function import(): int
    {
        if (! $this->files->isDirectory($this->dir)) {
            return 0;
        }

        $done = 0;
        $fresh = Carbon::now()->subHours(self::MAX_AGE_HOURS)->getTimestamp();
        $paths = $this->files->glob($this->dir.'/*.json');
        sort($paths);

        foreach ($paths as $path) {
            $id = basename($path, '.json');
            if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) !== 1 || $this->files->lastModified($path) < $fresh) {
                continue;
            }
            if (OwnerMessage::query()->where('external_id', $id)->exists()) {
                continue;
            }
            $done += $this->importOne($id, $path) ? 1 : 0;
        }

        return $done;
    }

    private function importOne(string $id, string $path): bool
    {
        try {
            $data = json_decode($this->files->get($path), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->messages->rejectFromInbox($id, 'Файл ящика — не JSON: '.$e->getMessage());

            return false;
        }
        if (! is_array($data)) {
            $this->messages->rejectFromInbox($id, 'Файл ящика — не объект JSON.');

            return false;
        }

        if (isset($data['cancel'])) {
            $target = is_string($data['cancel']) ? $data['cancel'] : '';
            $this->messages->cancelByExternalId($target);
            // Отмена тоже запоминается — чтобы не разбирать файл каждую минуту.
            $this->messages->rejectFromInbox($id, 'Отмена сообщения '.$target.' выполнена.', warn: false);

            return true;
        }

        $rawText = $data['text'] ?? null;
        $rawFile = $data['file'] ?? null;
        $rawName = $data['file_name'] ?? null;
        $rawSendAt = $data['send_at'] ?? null;

        $file = $this->attachment($rawFile);
        if ($rawFile !== null && $file === null) {
            $this->messages->rejectFromInbox($id, 'Вложение не найдено в ящике.');

            return false;
        }

        $validator = $this->validator->make([
            'text' => $rawText,
            'file' => $file !== null ? new File($file) : null,
            'file_name' => $rawName,
            'send_at' => $rawSendAt,
        ], $this->rules->rules(), $this->rules->messages());

        if ($validator->fails()) {
            $this->messages->rejectFromInbox($id, implode(' ', $validator->errors()->all()));

            return false;
        }

        $this->messages->createFromInbox(
            $id,
            is_string($rawText) && trim($rawText) !== '' ? $rawText : null,
            $file,
            is_string($rawName) && $rawName !== '' ? $rawName : null,
            is_string($rawSendAt) && $rawSendAt !== '' ? Carbon::parse($rawSendAt) : null,
        );

        return true;
    }

    /** Только files/<имя> внутри ящика: без «..» и подпапок. */
    private function attachment(mixed $name): ?string
    {
        if (! is_string($name) || preg_match('#^files/[^/\\\\]+$#u', $name) !== 1 || str_contains($name, '..')) {
            return null;
        }
        $path = $this->dir.'/'.$name;

        return $this->files->isFile($path) ? $path : null;
    }
}
