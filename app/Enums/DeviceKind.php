<?php

declare(strict_types=1);

namespace App\Enums;

/** Что можно поставить на план. Слаботочка идёт в расчёт по желанию заказчика. */
enum DeviceKind: string
{
    case Socket = 'socket';
    case SocketIp44 = 'socket_ip44';
    case Switch = 'switch';
    case Switch2 = 'switch_2';
    case Lamp = 'lamp';
    case LampOutdoor = 'lamp_outdoor';
    case Panel = 'panel';
    case PowerOutlet = 'power_outlet';
    case Stove = 'stove';
    case Riser = 'riser';
    case JunctionBox = 'junction_box';
    case Lan = 'lan';
    case Camera = 'camera';
    case Intercom = 'intercom';

    public function label(): string
    {
        return match ($this) {
            self::Socket => 'Розетка',
            self::SocketIp44 => 'Розетка IP44',
            self::Switch => 'Выключатель',
            self::Switch2 => 'Выключатель двухклавишный',
            self::Lamp => 'Светильник',
            self::LampOutdoor => 'Наружный светильник',
            self::Panel => 'Щит',
            self::PowerOutlet => 'Силовой вывод (котёл, бойлер, насос)',
            self::Stove => 'Электроплита',
            self::Riser => 'Стояк между этажами',
            self::JunctionBox => 'Распаечная коробка',
            self::Lan => 'Интернет-розетка',
            self::Camera => 'Камера видеонаблюдения',
            self::Intercom => 'Домофон',
        };
    }

    /** Короткая подпись на плане. */
    public function mark(): string
    {
        return match ($this) {
            self::Socket => 'Р',
            self::SocketIp44 => 'Р44',
            self::Switch => 'В',
            self::Switch2 => 'В2',
            self::Lamp => 'С',
            self::LampOutdoor => 'СН',
            self::Panel => 'ЩР',
            self::PowerOutlet => 'СВ',
            self::Stove => 'ЭП',
            self::Riser => 'СТ',
            self::JunctionBox => 'КР',
            self::Lan => 'LAN',
            self::Camera => 'К',
            self::Intercom => 'Д',
        };
    }

    public function isLowCurrent(): bool
    {
        return in_array($this, [self::Lan, self::Camera, self::Intercom], true);
    }
}
