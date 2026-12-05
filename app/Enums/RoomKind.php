<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Тип комнаты — от него зависят розеточные группы (владелец 05.12.2026): кухня — 3 группы,
 * санузел — своя, гостиная с прихожей — одна на двоих, спальня и кабинет — каждая своя,
 * остальное — по соседству, по 6 розеток.
 */
enum RoomKind: string
{
    case Kitchen = 'kitchen';
    case Bathroom = 'bathroom';
    case Living = 'living';
    case Hall = 'hall';
    case Bedroom = 'bedroom';
    case Office = 'office';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Kitchen => 'Кухня',
            self::Bathroom => 'Санузел',
            self::Living => 'Гостиная',
            self::Hall => 'Прихожая, холл',
            self::Bedroom => 'Спальня',
            self::Office => 'Кабинет',
            self::Other => 'Другое',
        };
    }

    /** Сколько розеточных групп на комнату; null — комната не задаёт группы (по соседству). */
    public function socketGroups(): ?int
    {
        return match ($this) {
            self::Kitchen => 3,
            self::Bathroom, self::Living, self::Hall, self::Bedroom, self::Office => 1,
            self::Other => null,
        };
    }
}
