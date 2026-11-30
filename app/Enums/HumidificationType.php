<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Что за закупка по увлажнению воздуха — по предмету: поставка оборудования,
 * монтаж или обслуживание и ремонт. Определяется по тексту, не хранится.
 */
enum HumidificationType: string
{
    case Supply = 'supply';
    case Install = 'install';
    case Service = 'service';

    /** Признаки в предмете — те же, что ищет лента (ILIKE), в нижнем регистре. */
    public const SERVICE_WORDS = ['обслуживан', 'ремонт', 'сервисн'];

    public const INSTALL_WORDS = ['монтаж', 'установк', 'устройств'];

    public static function detect(string $subject): self
    {
        $lower = mb_strtolower($subject);
        foreach (self::SERVICE_WORDS as $word) {
            if (str_contains($lower, $word)) {
                return self::Service;
            }
        }
        foreach (self::INSTALL_WORDS as $word) {
            if (str_contains($lower, $word)) {
                return self::Install;
            }
        }

        return self::Supply;
    }

    public function label(): string
    {
        return match ($this) {
            self::Supply => 'Поставка',
            self::Install => 'Монтаж',
            self::Service => 'Обслуживание',
        };
    }
}
