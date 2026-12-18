<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EstimateFileStatus;
use App\Enums\LineMatch;
use App\Jobs\ParseEstimateFile;
use App\Models\EstimateFile;
use Illuminate\Console\Command;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Перечитать прочитанные файлы смет после исправления разбора. Файлы, где человек
 * уже сопоставил или исключил позиции вручную, не трогаем: перечитка сбросила бы его работу.
 */
class ReparseEstimatesCommand extends Command
{
    protected $signature = 'estimates:reparse';

    protected $description = 'Перечитать файлы смет без ручных правок (после исправления разбора)';

    public function handle(Dispatcher $bus): int
    {
        $queued = 0;
        EstimateFile::query()
            ->where('status', EstimateFileStatus::Parsed->value)
            ->whereDoesntHave('lines', fn (Builder $lines): Builder => $lines->where('match', '!=', LineMatch::Auto->value))
            ->chunkById(200, function (Collection $files) use ($bus, &$queued): void {
                foreach ($files as $file) {
                    /** @var EstimateFile $file */
                    $bus->dispatch(new ParseEstimateFile($file));
                    $queued++;
                }
            });

        $this->info('Поставлено на перечитку файлов: '.$queued);

        return self::SUCCESS;
    }
}
