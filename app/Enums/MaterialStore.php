<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Магазины, откуда берём цены материалов. Порядок — приоритет (решение владельца 04.12.2026):
 * сначала Леман ПРО, потом ВсеИнструменты, ЭТМ — после договора.
 */
enum MaterialStore: string
{
    case Lemana = 'lemana';
    case Vseinstrumenti = 'vseinstrumenti';
    case Etm = 'etm';

    public function label(): string
    {
        return match ($this) {
            self::Lemana => 'Леман ПРО',
            self::Vseinstrumenti => 'ВсеИнструменты',
            self::Etm => 'ЭТМ',
        };
    }

    /** Домен сайта: ссылка на товар принимается только с него (и его поддоменов). */
    public function host(): string
    {
        return match ($this) {
            self::Lemana => 'lemanapro.ru',
            self::Vseinstrumenti => 'vseinstrumenti.ru',
            self::Etm => 'etm.ru',
        };
    }

    public function owns(string $url): bool
    {
        $host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === $this->host() || str_ends_with($host, '.'.$this->host());
    }
}
