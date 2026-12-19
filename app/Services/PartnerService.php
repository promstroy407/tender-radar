<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\PartnerChange;
use App\Data\PartnerImportResult;
use App\Enums\PartnerKind;
use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Партнёры по увлажнению: список по этапам, смена этапа, загрузка базы из CSV.
 */
class PartnerService
{
    /** Через сколько дней напомнить, если партнёр молчит. */
    public const REMIND_AFTER_DAYS = 3;

    /** Колонки CSV-таблицы базы (выгрузка таблицы Claude «Партнёры по увлажнению»). */
    private const COLUMNS = [
        'name' => 'Название',
        'kind' => 'Кто',
        'city' => 'Город',
        'region' => 'Регион',
        'channel' => 'Канал',
        'status' => 'Статус',
        'date' => 'Дата',
        'note' => 'Ответ / заметка',
        'email' => 'Почта',
        'site' => 'Сайт',
        'vk' => 'ВК',
        'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram',
        'max' => 'MAX',
        'phone' => 'Телефон',
        'source_url' => '2ГИС',
    ];

    /** Длина строковых колонок по схеме БД. */
    private const LIMITS = [
        'name' => 255, 'city' => 100, 'region' => 100, 'channel' => 32, 'email' => 255, 'site' => 500,
        'vk' => 255, 'whatsapp' => 255, 'telegram' => 255, 'max' => 255, 'phone' => 255, 'source_url' => 500,
    ];

    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * Сколько партнёров на каждом этапе.
     *
     * @return array<string, int>
     */
    public function counts(?PartnerKind $kind, ?string $region): array
    {
        $rows = $this->filtered($kind, $region)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [];
        foreach (PartnerStatus::cases() as $status) {
            $counts[$status->value] = (int) ($rows[$status->value] ?? 0);
        }

        return $counts;
    }

    /**
     * @return Collection<int, Partner>
     */
    public function list(PartnerStatus $status, ?PartnerKind $kind, ?string $region): Collection
    {
        return $this->filtered($kind, $region)
            ->where('status', $status->value)
            ->orderByRaw('remind_on is null, remind_on')
            ->orderBy('region')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Builder<Partner>
     */
    private function filtered(?PartnerKind $kind, ?string $region): Builder
    {
        $query = Partner::query();

        if ($kind !== null) {
            $query->where('kind', $kind->value);
        }

        if ($region !== null) {
            $query->where('region', $region);
        }

        return $query;
    }

    /**
     * Регионы, которые есть в базе, — для фильтра.
     *
     * @return list<string>
     */
    public function regions(): array
    {
        /** @var list<string> $regions */
        $regions = Partner::query()->whereNotNull('region')->distinct()->orderBy('region')->pluck('region')->all();

        return $regions;
    }

    public function changeStatus(Partner $partner, PartnerStatus $status): Partner
    {
        $partner->status = $status;

        if ($status->isContacted() && $partner->contacted_at === null) {
            $partner->contacted_at = now();
        }

        // Ждём ответа — напомнить через три дня; соглашение, отказ и «нет связи» — без напоминаний.
        $partner->remind_on = match ($status) {
            PartnerStatus::Asked, PartnerStatus::OfferSent => Carbon::today()->addDays(self::REMIND_AFTER_DAYS),
            PartnerStatus::Agreement, PartnerStatus::Refused, PartnerStatus::NoContact => null,
            default => $partner->remind_on,
        };

        $partner->save();

        return $partner;
    }

    public function update(Partner $partner, PartnerChange $change): Partner
    {
        $partner->fill([
            'remind_on' => $change->remindOn?->toDateString(),
            'note' => $change->note,
        ])->save();

        return $partner;
    }

    /**
     * Загружает базу из CSV (первая строка — названия колонок). Фирма с той же
     * карточкой 2ГИС обновляется: контакты — из файла, этап — только если в базе он «Новый».
     */
    public function import(string $path): PartnerImportResult
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Не удалось открыть файл.');
        }

        try {
            $header = fgetcsv($handle, escape: '');
            if ($header === false) {
                throw new RuntimeException('Файл пустой.');
            }

            $index = $this->columnIndex($header);

            return $this->db->transaction(function () use ($handle, $index): PartnerImportResult {
                $created = $updated = $skipped = 0;

                while (($row = fgetcsv($handle, escape: '')) !== false) {
                    $data = $this->rowData($row, $index);
                    if ($data === null) {
                        $skipped++;

                        continue;
                    }

                    $existing = $data['source_url'] !== null
                        ? Partner::query()->where('source_url', $data['source_url'])->first()
                        : Partner::query()->where('name', $data['name'])->where('city', $data['city'])->first();

                    if ($existing === null) {
                        Partner::query()->create($data);
                        $created++;

                        continue;
                    }

                    if ($existing->status !== PartnerStatus::New) {
                        unset($data['status'], $data['contacted_at'], $data['note']);
                    }
                    $existing->fill($data)->save();
                    $updated++;
                }

                return new PartnerImportResult($created, $updated, $skipped);
            });
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  array<int, string|null>  $header
     * @return array<string, int>
     */
    private function columnIndex(array $header): array
    {
        // Excel добавляет в начало файла метку BOM — убираем.
        $header = array_map(fn (?string $cell): string => trim(str_replace("\u{FEFF}", '', (string) $cell)), $header);

        $index = [];
        foreach (self::COLUMNS as $key => $title) {
            $position = array_search($title, $header, true);
            if ($position !== false) {
                $index[$key] = (int) $position;
            }
        }

        if (! isset($index['name'], $index['kind'])) {
            throw new RuntimeException('Нет колонок «Название» и «Кто» — это не таблица партнёров.');
        }

        return $index;
    }

    /**
     * Строка файла → поля партнёра; null — строку пропускаем (нет названия или вида).
     *
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $index
     * @return array<string, mixed>|null
     */
    private function rowData(array $row, array $index): ?array
    {
        $cell = function (string $key) use ($row, $index): ?string {
            if (! isset($index[$key])) {
                return null;
            }
            $value = trim((string) ($row[$index[$key]] ?? ''));
            // Телефон в таблице записан с апострофом, чтобы остаться текстом.
            $value = ltrim($value, "'");

            return $value === '' ? null : $value;
        };

        $name = $cell('name');
        $kind = PartnerKind::fromLabel((string) $cell('kind'));
        if ($name === null || $kind === null) {
            return null;
        }

        $status = PartnerStatus::fromLabel((string) $cell('status')) ?? PartnerStatus::New;
        $date = $cell('date');
        $contactedAt = null;
        // Дата из таблицы: «2026-12-19» или «19.12.2026».
        if ($date !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) === 1) {
            $contactedAt = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3]);
        } elseif ($date !== null && preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $date, $m) === 1) {
            $contactedAt = Carbon::create((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        $data = [
            'name' => $name,
            'kind' => $kind,
            'status' => $status,
            'contacted_at' => $contactedAt ?? ($status->isContacted() ? now() : null),
            'note' => $cell('note'),
        ];

        foreach (self::LIMITS as $key => $limit) {
            $value = $cell($key);
            $data[$key] = $value === null ? null : mb_substr($value, 0, $limit);
        }

        // Почта — только похожая на адрес; несколько адресов через пробел допускаются.
        if ($data['email'] !== null && ! str_contains((string) $data['email'], '@')) {
            $data['email'] = null;
        }

        return $data;
    }
}
