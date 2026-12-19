<?php

declare(strict_types=1);

namespace App\Enums;

/** Кто партнёр: кому предлагаем рекомендовать системы увлажнения заказчикам. */
enum PartnerKind: string
{
    case Designer = 'designer';
    case Builder = 'builder';
    case Climate = 'climate';
    case Renovation = 'renovation';
    case SmartHome = 'smart_home';
    case Engineer = 'engineer';

    public function label(): string
    {
        return match ($this) {
            self::Designer => 'Дизайнеры',
            self::Builder => 'Строители домов',
            self::Climate => 'Климат и кондиционеры',
            self::Renovation => 'Ремонт квартир',
            self::SmartHome => 'Умный дом и автоматика',
            self::Engineer => 'Проектировщики',
        };
    }

    /** По подписи из таблицы базы: «Дизайнеры» → Designer. */
    public static function fromLabel(string $label): ?self
    {
        foreach (self::cases() as $case) {
            if (mb_strtolower($case->label()) === mb_strtolower(trim($label))) {
                return $case;
            }
        }

        return null;
    }
}
