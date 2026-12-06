<?php

declare(strict_types=1);

namespace App\Services\Design\Sheets;

use App\Enums\DeviceKind;
use App\Services\Design\Calculation\GroupKind;
use App\Services\Design\Calculation\GroupResult;

/**
 * Освещение и розетки — на разных листах (владелец 05.12.2026: «на одном чертеже не понятно»),
 * как в ручном проекте дома: «План сети электроосвещения» и «План розеточной и силовой сети».
 */
enum PlanSheetKind: string
{
    case Lighting = 'lighting';
    case Power = 'power';

    public function title(string $floor): string
    {
        return match ($this) {
            self::Lighting => 'План сети электроосвещения: '.$floor,
            self::Power => 'План розеточной и силовой сети: '.$floor,
        };
    }

    /** Щит, стояк и распаечные коробки — на обоих листах: от них идут трассы. */
    public function shows(DeviceKind $kind): bool
    {
        if (in_array($kind, [DeviceKind::Panel, DeviceKind::Riser, DeviceKind::JunctionBox], true)) {
            return true;
        }
        $light = in_array($kind, [DeviceKind::Lamp, DeviceKind::LampOutdoor, DeviceKind::Switch, DeviceKind::Switch2], true);

        return $this === self::Lighting ? $light : ! $light;
    }

    public function showsGroup(GroupResult $group): bool
    {
        return ($group->kind === GroupKind::Light) === ($this === self::Lighting);
    }
}
