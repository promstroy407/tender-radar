<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\EisSource;
use App\Services\Eis\EisException;
use App\Services\Eis\EisImporter;
use App\Services\Eis\EisImportLog;
use App\Services\Eis\NoticeImporter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Сбор одного региона за один день — в фоне: у Москвы за день сотни файлов.
 * Контракты (победители) и извещения о закупках собираются отдельными заданиями.
 */
class ImportEisDay implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 1200;

    public int $tries = 2;

    public int $backoff = 300;

    public function __construct(
        public readonly string $regionCode,
        public readonly string $date,
        public readonly EisSource $source = EisSource::Contracts,
    ) {}

    public function uniqueId(): string
    {
        return $this->source->value.'|'.$this->regionCode.'|'.$this->date;
    }

    public function handle(EisImporter $contracts, NoticeImporter $notices, EisImportLog $log): void
    {
        $date = Carbon::parse($this->date);

        try {
            $log->recordSuccess(match ($this->source) {
                EisSource::Contracts => $contracts->importDay($this->regionCode, $date),
                EisSource::Notices => $notices->importDay($this->regionCode, $date),
            });
        } catch (EisException $e) {
            // Ошибка ЕИС (нет токена, сбой сервиса) — в журнал; повтор — по расписанию.
            $log->recordError($this->regionCode, $date, $e->getMessage(), $this->source);
        }
    }
}
