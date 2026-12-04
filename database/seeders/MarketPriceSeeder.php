<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PriceSection;
use App\Models\PriceItem;
use App\Services\MoneyFormatter;
use App\Services\OwnerMessages\OwnerMessageService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

/**
 * Рыночные цены из database/data/market_prices.json — их раз в день дополняет задача
 * поиска цен (2–4 открытых прайса, с адресами). Позиции, которой ещё нет в прайсе,
 * создаётся (с ключевыми словами из файла).
 *
 * Решение заказчика 04.12.2026 (вместо правила 26.11): цена, вписанная вручную, главнее
 * рынка. Максимальная рыночная цена записывается, только если цены нет или она сама была
 * рыночной. Если ваша цена ниже рыночного максимума больше чем на 30 %, владельцу уходит
 * подсказка в Telegram. Всё — только при новой проверке (дата в файле позже даты в базе).
 * Запускается при каждой выкладке (db:seed), повтор ничего не меняет.
 */
class MarketPriceSeeder extends Seeder
{
    public const FILE = 'data/market_prices.json';

    /** Ваша цена ниже рыночного максимума больше чем на столько процентов — подсказка. */
    public const HINT_BELOW_PERCENT = 30;

    public function run(OwnerMessageService $messages, MoneyFormatter $money): void
    {
        $path = database_path(self::FILE);
        if (! is_file($path)) {
            return;
        }

        $data = json_decode((string) file_get_contents($path), true);
        $entries = is_array($data) && is_array($data['items'] ?? null) ? $data['items'] : [];

        $hints = [];
        foreach ($entries as $entry) {
            $parsed = is_array($entry) ? $this->parse($entry) : null;
            if ($parsed === null) {
                Log::warning('Рыночная цена пропущена: запись неполная.', ['entry' => $entry]);

                continue;
            }

            $item = PriceItem::query()->firstOrNew(['name' => $parsed['name'], 'unit' => $parsed['unit']]);
            if (! $item->exists) {
                $item->fill(['section' => $parsed['section'], 'keywords' => $parsed['keywords'], 'is_active' => true]);
            }
            if ($item->exists && $item->market_checked_at !== null && $item->market_checked_at->toDateString() >= $parsed['checked_at']) {
                continue;
            }

            $item->fill(['market_sources' => $parsed['sources'], 'market_checked_at' => $parsed['checked_at']]);
            $max = $item->marketPriceKopecks();
            $manual = $item->work_price_kopecks !== null && ! $item->work_price_is_market;
            if ($max !== null && ! $manual && ($item->work_price_kopecks === null || $item->work_price_kopecks < $max)) {
                $item->work_price_kopecks = $max;
                $item->work_price_is_market = true;
            }
            if ($max !== null && $manual && $item->work_price_kopecks * 100 < $max * (100 - self::HINT_BELOW_PERCENT)) {
                $hints[] = sprintf(
                    '• %s: ваша %s, рынок до %s за %s',
                    $item->name,
                    $money->format((int) $item->work_price_kopecks),
                    $money->format($max),
                    $item->unit,
                );
            }
            $item->save();
        }

        if ($hints !== []) {
            $messages->create(
                'Рыночные цены: ваша цена заметно ниже рынка (больше чем на '.self::HINT_BELOW_PERCENT." %). Ничего не менял — решайте сами, правка в «Прайсе работ».\n".implode("\n", $hints),
                null,
                null,
                null,
            );
        }
    }

    /**
     * @param  array<mixed>  $entry
     * @return array{name: string, unit: string, section: PriceSection, keywords: string, checked_at: string, sources: list<array{title: string, url: string, price_kopecks: int, note?: string}>}|null
     */
    private function parse(array $entry): ?array
    {
        $name = is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
        $unit = is_string($entry['unit'] ?? null) ? $entry['unit'] : '';
        $section = is_string($entry['section'] ?? null) ? PriceSection::tryFrom($entry['section']) : null;
        $keywords = is_string($entry['keywords'] ?? null) ? trim($entry['keywords']) : '';
        $checkedAt = is_string($entry['checked_at'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $entry['checked_at']) === 1 ? $entry['checked_at'] : null;

        $sources = [];
        foreach (is_array($entry['sources'] ?? null) ? $entry['sources'] : [] as $source) {
            if (! is_array($source)) {
                continue;
            }
            $title = is_string($source['title'] ?? null) ? trim($source['title']) : '';
            $url = is_string($source['url'] ?? null) ? $source['url'] : '';
            $price = $source['price_kopecks'] ?? null;
            if ($title === '' || ! str_starts_with($url, 'https://') || ! is_int($price) || $price <= 0) {
                continue;
            }
            $sources[] = array_filter([
                'title' => mb_substr($title, 0, 255),
                'url' => mb_substr($url, 0, 1000),
                'price_kopecks' => $price,
                'note' => is_string($source['note'] ?? null) ? mb_substr($source['note'], 0, 255) : null,
            ], fn (mixed $value): bool => $value !== null);
        }

        if ($name === '' || mb_strlen($name) > 255 || ! in_array($unit, ['м', 'шт', 'компл', 'точка', 'услуга'], true)
            || $section === null || $keywords === '' || $checkedAt === null || $sources === []) {
            return null;
        }

        /** @var list<array{title: string, url: string, price_kopecks: int, note?: string}> $sources */
        return ['name' => $name, 'unit' => $unit, 'section' => $section, 'keywords' => $keywords, 'checked_at' => $checkedAt, 'sources' => $sources];
    }
}
