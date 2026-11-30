<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Eis\EisProbe;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Проверка ЕИС в фоне: запрос и ожидание архива могут занять до пары минут.
 */
class RunEisProbe implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    /**
     * По умолчанию — реестр контрактов Марий Эл; для новых типов документов (извещения
     * о закупках, 223-ФЗ) — свои регион, подсистема, тип и закон.
     */
    public function __construct(
        public readonly string $region = '12',
        public readonly string $subsystem = 'RGK',
        public readonly ?string $documentType = null,
        public readonly string $law = '44',
        public readonly ?string $date = null,
    ) {}

    public function handle(EisProbe $probe): void
    {
        $probe->run($this->region, $this->date, $this->subsystem, $this->documentType, $this->law);
    }
}
