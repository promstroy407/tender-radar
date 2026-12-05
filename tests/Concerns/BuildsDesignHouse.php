<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\DeviceKind;
use App\Enums\MountingMethod;
use App\Enums\StoveType;
use App\Enums\SupplyPhases;
use App\Models\DesignDevice;
use App\Models\DesignFloor;
use App\Models\DesignProject;

/** Тестовый дом раздела «Проект»: общий для расчёта групп и ведомости материалов. */
trait BuildsDesignHouse
{
    /**
     * Дом на одном этаже: щит в углу, свет, розетки и розетка IP44 без номеров групп.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function houseWithLayout(array $attributes = []): DesignProject
    {
        $project = DesignProject::factory()->create($attributes + [
            'phases' => SupplyPhases::Single,
            'stove' => StoveType::Gas,
            'mounting' => MountingMethod::NewBuild,
            'allowed_power_w' => 10_000,
        ]);
        $floor = $this->floor($project, 1);
        $this->device($floor, DeviceKind::Panel, 0, 0);
        $this->device($floor, DeviceKind::Lamp, 100, 0);
        $this->device($floor, DeviceKind::Lamp, 200, 0);
        $this->device($floor, DeviceKind::Switch, 100, 100);
        $this->device($floor, DeviceKind::Socket, 0, 300);
        $this->device($floor, DeviceKind::Socket, 0, 400);
        $this->device($floor, DeviceKind::SocketIp44, 300, 300);

        return $project;
    }

    private function floor(DesignProject $project, int $position, string $name = '1 этаж'): DesignFloor
    {
        return DesignFloor::factory()->for($project, 'project')->create([
            'name' => $name,
            'position' => $position,
            // Рамка 100 px = дом 1000 мм: 1 px = 10 мм.
            'frame_x' => 0,
            'frame_y' => 0,
            'frame_w' => 100,
            'frame_h' => 100,
            'length_mm' => 1000,
            'width_mm' => 1000,
        ]);
    }

    private function device(DesignFloor $floor, DeviceKind $kind, int $x, int $y, ?int $group = null): DesignDevice
    {
        return DesignDevice::query()->create([
            'design_floor_id' => $floor->id,
            'kind' => $kind,
            'x' => $x,
            'y' => $y,
            'group_no' => $group,
        ]);
    }
}
