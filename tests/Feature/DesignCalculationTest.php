<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeviceKind;
use App\Enums\MountingMethod;
use App\Enums\PriceSection;
use App\Enums\RoomKind;
use App\Enums\StoveType;
use App\Enums\SupplyPhases;
use App\Models\DesignProject;
use App\Models\DesignRoom;
use App\Models\Estimate;
use App\Models\PriceItem;
use App\Models\Region;
use App\Models\User;
use App\Services\Design\Calculation\DesignCalculator;
use App\Services\Design\Calculation\GroupColors;
use App\Services\Design\Calculation\GroupKind;
use App\Services\Design\Calculation\GroupResult;
use App\Services\Design\Calculation\WorkLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDesignHouse;
use Tests\TestCase;

/**
 * Этап 2 раздела «Проект»: расчёт по расстановке. Ожидаемые числа посчитаны
 * вручную по правилам DesignCalculator (масштаб 1 px = 10 мм).
 */
class DesignCalculationTest extends TestCase
{
    use BuildsDesignHouse;
    use RefreshDatabase;

    public function test_single_phase_house_groups_cables_and_works(): void
    {
        $project = $this->houseWithLayout();

        $calc = app(DesignCalculator::class)->calculate($project);

        $this->assertSame([], $calc->problems);
        $this->assertCount(3, $calc->groups);
        [$light, $sockets, $ip44] = $calc->groups;

        // Свет: 2 светильника × 60 Вт; трасса 400 px = 4 м × 1,15 = 4,6 + опуски 0,5+0,5+1,5 + 1,5 в щите.
        $this->assertSame(1, $light->number);
        $this->assertSame(GroupKind::Light, $light->kind);
        $this->assertTrue($light->auto);
        $this->assertSame(0.12, $light->powerKw);
        $this->assertSame('АВ C10 1P', $light->breaker);
        $this->assertSame('ВВГнг(А)-LS 3×1,5', $light->cable);
        $this->assertSame(8.6, $light->lengthM);

        // Розетки этажа: 2 × 0,4 кВт; трасса 4,6 + опуски 2 × 2 + 1,5.
        $this->assertSame(GroupKind::Sockets, $sockets->kind);
        $this->assertSame(0.8, $sockets->powerKw);
        $this->assertSame('АВДТ C16 1P+N 30 мА', $sockets->breaker);
        $this->assertSame('ВВГнг(А)-LS 3×2,5', $sockets->cable);
        $this->assertSame(10.1, $sockets->lengthM);

        // Розетка IP44 — своя линия как под прибор, 2,2 кВт; 600 px = 6,9 м + 2 + 1,5.
        $this->assertSame(2.2, $ip44->powerKw);
        $this->assertSame(10.4, $ip44->lengthM);
        $this->assertTrue($ip44->ok());

        // СП 256: газовая плита — 4,5 кВт, cos 0,96, 220 В → 21,3 А. Разрешено 10 кВт → 45,5 А → C50, кабель 3×6.
        $this->assertSame(4.5, $calc->designKw);
        $this->assertSame(21.3, $calc->designCurrentA);
        $this->assertSame('C50 2P', $calc->inputBreaker);
        $this->assertSame('ВВГнг(А)-LS 3×6', $calc->inputCable);
        $this->assertSame(0.73, $calc->inputDropPercent);
        // Модули: ввод 2 + 1 + 2 + 2 = 7, с запасом 20 % — 9 → щит на 12.
        $this->assertSame(9, $calc->panelModules);
        $this->assertSame(12, $calc->panelSize);
        $this->assertSame([], $calc->phaseLoadsKw);

        $works = $this->works($calc->works);
        $this->assertSame(1.0, $works['Сборка и установка щита ЩР-1 на 12 модулей']);
        // Установка автоматов и дифавтоматов — в сборке щита (владелец 05.12).
        $this->assertArrayNotHasKey('Установка автоматического выключателя', $works);
        $this->assertArrayNotHasKey('Установка УЗО и дифавтоматов', $works);
        $this->assertSame(9.0, $works['Прокладка кабеля ВВГнг(А)-LS 3×1,5 на скобах по стене под штукатурку']);
        $this->assertSame(21.0, $works['Прокладка кабеля ВВГнг(А)-LS 3×2,5 на скобах по стене под штукатурку']);
        $this->assertSame(12.0, $works['Прокладка кабеля ВВГнг(А)-LS 3×6 открыто (ввод от ЩУ)']);
        $this->assertSame(4.0, $works['Установка подрозетника']);
        $this->assertSame(3.0, $works['Установка розетки с заземлением']);
        $this->assertSame(1.0, $works['Установка выключателя одноклавишного']);
        $this->assertSame(2.0, $works['Установка потолочного светильника']);
        $this->assertArrayNotHasKey('Штробление стен под кабель', $works);
    }

    public function test_many_sockets_are_split_evenly_by_six_neighbours(): void
    {
        $project = DesignProject::factory()->create();
        $floor = $this->floor($project, 1);
        $this->device($floor, DeviceKind::Panel, 0, 0);
        // 14 розеток по линии: ближние к щиту — в первой группе, дальние — в последней.
        for ($i = 1; $i <= 14; $i++) {
            $this->device($floor, DeviceKind::Socket, $i * 50, 0);
        }

        $calc = app(DesignCalculator::class)->calculate($project);

        $sockets = array_values(array_filter($calc->groups, fn ($g) => str_starts_with($g->title, 'Розетки')));
        $this->assertCount(3, $sockets);
        // 14 розеток — 3 группы поровну: 5, 5, 4.
        $this->assertSame(['Розетка' => 5], $sockets[0]->devices);
        $this->assertSame(['Розетка' => 4], $sockets[2]->devices);
        $this->assertSame('Розетки: 1 этаж (1 из 3)', $sockets[0]->title);
        // Сечение не раздувается: короткие группы — 3×2,5.
        $this->assertSame('ВВГнг(А)-LS 3×2,5', $sockets[2]->cable);
        // Трасса для чертежа: от щита через 5 ближних розеток.
        $this->assertSame([[0, 0], [50, 0], [100, 0], [150, 0], [200, 0], [250, 0]], $sockets[0]->routes[$floor->id][0]);
    }

    public function test_socket_groups_follow_rooms(): void
    {
        $project = DesignProject::factory()->create();
        $floor = $this->floor($project, 1);
        $this->device($floor, DeviceKind::Panel, 0, 0);
        $room = fn (RoomKind $kind, int $x, int $y, int $w = 200, int $h = 200) => DesignRoom::query()->create(['design_floor_id' => $floor->id, 'kind' => $kind, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h]);
        $room(RoomKind::Kitchen, 0, 0);
        $room(RoomKind::Bathroom, 300, 0);
        $room(RoomKind::Living, 600, 0);
        $room(RoomKind::Hall, 900, 0);
        $room(RoomKind::Bedroom, 0, 300);
        foreach ([[20, 20], [60, 20], [100, 20], [140, 20], [180, 20]] as [$x, $y]) {
            $this->device($floor, DeviceKind::Socket, $x, $y);
        }
        $this->device($floor, DeviceKind::Socket, 350, 50);
        $this->device($floor, DeviceKind::SocketIp44, 400, 50);
        $this->device($floor, DeviceKind::Socket, 650, 50);
        $this->device($floor, DeviceKind::Socket, 700, 50);
        $this->device($floor, DeviceKind::Socket, 950, 50);
        $this->device($floor, DeviceKind::Socket, 50, 350);
        $this->device($floor, DeviceKind::Socket, 100, 350);
        // Вне комнат.
        $this->device($floor, DeviceKind::Socket, 1500, 1500);

        $groups = [];
        foreach (app(DesignCalculator::class)->calculate($project)->groups as $group) {
            $groups[$group->title] = $group->devices;
        }

        // Кухня — 3 группы (5 розеток: 2, 2, 1), санузел — своя с IP44, гостиная с прихожей — одна, спальня — своя.
        $this->assertSame(['Розетка' => 2], $groups['Розетки: кухня, 1 этаж (1 из 3)']);
        $this->assertSame(['Розетка' => 1], $groups['Розетки: кухня, 1 этаж (3 из 3)']);
        $this->assertSame(['Розетка' => 1, 'Розетка IP44' => 1], $groups['Розетки: санузел, 1 этаж']);
        $this->assertSame(['Розетка' => 3], $groups['Розетки: гостиная и прихожая, 1 этаж']);
        $this->assertSame(['Розетка' => 2], $groups['Розетки: спальня, 1 этаж']);
        $this->assertSame(['Розетка' => 1], $groups['Розетки: 1 этаж']);
        $this->assertCount(7, $groups);
        // Ввод 2 + 7 дифавтоматов по 2 = 16 модулей, с запасом — 20 → щит на «24 модуля», не «24 модулей».
        $this->assertSame('24 модуля', app(DesignCalculator::class)->calculate($project)->panelSizeLabel);
    }

    public function test_lighting_is_split_into_two_groups_at_least(): void
    {
        $project = DesignProject::factory()->create();
        $floor = $this->floor($project, 1);
        $this->device($floor, DeviceKind::Panel, 0, 0);
        foreach ([100, 200, 300, 400, 500] as $x) {
            $this->device($floor, DeviceKind::Lamp, $x, 100);
        }

        $titles = array_map(fn ($g) => $g->title.' '.json_encode($g->devices, JSON_UNESCAPED_UNICODE), app(DesignCalculator::class)->calculate($project)->groups);

        // Без комнат: 5 светильников на этаже — две группы (3 и 2), а не одна на весь этаж.
        $this->assertSame(['Освещение: 1 этаж (1 из 2) {"Светильник":3}', 'Освещение: 1 этаж (2 из 2) {"Светильник":2}'], $titles);

        // С комнатами: свет жилых комнат — отдельно от кухни, прихожей и санузла.
        DesignRoom::query()->create(['design_floor_id' => $floor->id, 'kind' => RoomKind::Living, 'x' => 0, 'y' => 0, 'w' => 250, 'h' => 300]);
        DesignRoom::query()->create(['design_floor_id' => $floor->id, 'kind' => RoomKind::Kitchen, 'x' => 260, 'y' => 0, 'w' => 300, 'h' => 300]);
        $groups = app(DesignCalculator::class)->calculate($project->fresh() ?? $project)->groups;
        $this->assertSame(['Освещение: жилые комнаты, 1 этаж', 'Освещение: кухня, прихожая, санузел, 1 этаж'], array_map(fn ($g) => $g->title, $groups));
        $this->assertSame('#c62828', app(GroupColors::class)->route($groups[0]));
    }

    public function test_repair_adds_chasing_and_cable_in_chase(): void
    {
        $project = $this->houseWithLayout(['mounting' => MountingMethod::Repair]);

        $works = $this->works(app(DesignCalculator::class)->calculate($project)->works);

        // Штроба по всей длине групп: 8,6 + 10,1 + 10,4 = 29,1 → 30 м.
        $this->assertSame(30.0, $works['Штробление стен под кабель']);
        $this->assertSame(21.0, $works['Прокладка кабеля ВВГнг(А)-LS 3×2,5 в штрабе']);
    }

    public function test_user_group_numbers_are_kept_and_auto_groups_follow(): void
    {
        $project = DesignProject::factory()->create(['allowed_power_w' => 10_000]);
        $floor = $this->floor($project, 1);
        $this->device($floor, DeviceKind::Panel, 0, 0);
        $this->device($floor, DeviceKind::Socket, 100, 0, 5);
        $this->device($floor, DeviceKind::Socket, 200, 0, 5);
        $this->device($floor, DeviceKind::Lamp, 0, 100);

        $calc = app(DesignCalculator::class)->calculate($project);

        $this->assertSame([5, 6], array_map(fn (GroupResult $g): int => $g->number, $calc->groups));
        $this->assertFalse($calc->groups[0]->auto);
        $this->assertTrue($calc->groups[1]->auto);
    }

    public function test_three_phase_supply_balances_groups_and_stove_takes_three_phases(): void
    {
        $project = DesignProject::factory()->create([
            'phases' => SupplyPhases::Three,
            'stove' => StoveType::Electric,
            'allowed_power_w' => 15_000,
        ]);
        $floor = $this->floor($project, 1);
        $this->device($floor, DeviceKind::Panel, 0, 0);
        $this->device($floor, DeviceKind::Stove, 100, 0);
        $this->device($floor, DeviceKind::Socket, 0, 100);
        $this->device($floor, DeviceKind::Socket, 0, 200);
        $this->device($floor, DeviceKind::Lamp, 100, 100);

        $calc = app(DesignCalculator::class)->calculate($project);

        $stove = collect($calc->groups)->first(fn (GroupResult $g): bool => $g->kind === GroupKind::Stove);
        $this->assertNotNull($stove);
        // 7 кВт / (√3 × 380 В) = 10,6 А → C16 3P, кабель 5×2,5.
        $this->assertTrue($stove->threePhase);
        $this->assertSame('АВДТ C16 3P+N 30 мА', $stove->breaker);
        $this->assertSame('ВВГнг(А)-LS 5×2,5', $stove->cable);
        $this->assertSame('L1–L3', $stove->phase);
        // СП 256: электроплита — 10 кВт; 15 кВт по договору → 22,8 А → C25 3P, кабель 5×6.
        $this->assertSame(10.0, $calc->designKw);
        $this->assertSame('C25 3P', $calc->inputBreaker);
        $this->assertSame('ВВГнг(А)-LS 5×6', $calc->inputCable);
        // Розетки 0,8 кВт — на L1, свет 0,06 — на L2; плита по 2,33 на фазу.
        $this->assertSame(['L1' => 3.13, 'L2' => 2.39, 'L3' => 2.33], $calc->phaseLoadsKw);
    }

    public function test_long_line_gets_thicker_cable_instead_of_voltage_drop(): void
    {
        $project = DesignProject::factory()->create(['allowed_power_w' => 10_000]);
        $floor = $this->floor($project, 1);
        $this->device($floor, DeviceKind::Panel, 0, 0);
        // 6000 px = 60 м по плану → 72,5 м кабеля; выделенная розетка 2,2 кВт:
        // 2,5 мм² — 7,0 %, 4 мм² — 4,6 % (вместе с вводом), 6 мм² — 3,3 % → берётся 6 мм².
        $this->device($floor, DeviceKind::SocketIp44, 6000, 0);

        $group = app(DesignCalculator::class)->calculate($project)->groups[0];

        $this->assertSame('ВВГнг(А)-LS 3×6', $group->cable);
        $this->assertLessThanOrEqual(4.0, $group->totalDropPercent);
        $this->assertTrue($group->ok());
    }

    public function test_problems_without_panel_or_scale(): void
    {
        $project = DesignProject::factory()->create();
        $floor = $this->floor($project, 1);
        $this->device($floor, DeviceKind::Socket, 10, 10);

        $calc = app(DesignCalculator::class)->calculate($project);
        $this->assertTrue($calc->hasProblems());
        $this->assertStringContainsString('Поставьте на план щит', implode(' ', $calc->problems));
        $this->assertSame([], $calc->works);

        $floor->update(['frame_w' => null, 'length_mm' => null]);
        $calc = app(DesignCalculator::class)->calculate($project->fresh() ?? $project);
        $this->assertStringContainsString('обведите дом рамкой', implode(' ', $calc->problems));
    }

    public function test_second_floor_cable_goes_through_risers(): void
    {
        $project = DesignProject::factory()->create(['allowed_power_w' => 10_000]);
        $first = $this->floor($project, 1);
        $this->device($first, DeviceKind::Panel, 0, 0);
        $this->device($first, DeviceKind::Riser, 200, 0);
        $second = $this->floor($project, 2, '2 этаж');
        $this->device($second, DeviceKind::Riser, 100, 0);
        $this->device($second, DeviceKind::Lamp, 300, 0);

        $group = app(DesignCalculator::class)->calculate($project)->groups[0];

        // 1,5 в щите + 3 м между этажами + щит→стояк 2 м × 1,15 + стояк→светильник 2 м × 1,15 + опуск 0,5.
        $this->assertSame(9.6, $group->lengthM);
        $this->assertSame('Освещение: 2 этаж', $group->title);
    }

    public function test_routes_are_drawn_on_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $project = $this->houseWithLayout();
        $floor = $project->floors()->firstOrFail();

        // Свет (группа 1): щит (0,0) → светильник (100,0) → светильник (200,0) → выключатель (100,100);
        // между точками не на одной линии — угол под прямым углом.
        $this->actingAs($admin)->get('/design/'.$project->id)->assertOk()
            ->assertSee('<polyline points="0,0 100,0 200,0 100,0 100,100"', false);
        $this->actingAs($admin)->get('/design-floors/'.$floor->id)->assertOk()
            ->assertSee('Трасса карандашом')
            ->assertSee('Ластик')
            ->assertSee('Распаечная коробка')
            ->assertSee('Выключатель двухклавишный')
            ->assertSee('"lines":[[[0,0],[100,0],[200,0],[100,0],[100,100]]]', false);
    }

    public function test_manual_route_replaces_automatic_one(): void
    {
        $admin = User::factory()->admin()->create();
        $project = $this->houseWithLayout();
        $floor = $project->floors()->firstOrFail();

        // Свет — группа 1. Своя трасса: вниз 300 px и вправо 200 px = 500 px × 10 мм = 5 м, запас 5 %.
        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/routes/1', ['points' => [[0, 0], [0, 300], [200, 300]]])
            ->assertOk()->assertJson(['saved' => 3]);

        $light = app(DesignCalculator::class)->calculate($project->fresh() ?? $project)->groups[0];
        $this->assertSame([[0, 0], [0, 300], [200, 300]], $light->routes[$floor->id][0]);
        $this->assertSame([$floor->id], $light->manualRouteFloors);
        // 1,5 в щите + опуски (2 светильника по 0,5 + выключатель 1,5) + 5 × 1,05.
        $this->assertEqualsWithDelta(9.25, $light->lengthM, 0.06);
        $this->actingAs($admin)->get('/design-floors/'.$floor->id)->assertSee('"manual":true', false);

        $this->actingAs($admin)->deleteJson('/design-floors/'.$floor->id.'/routes/1')->assertOk();
        $light = app(DesignCalculator::class)->calculate($project->fresh() ?? $project)->groups[0];
        $this->assertSame([], $light->manualRouteFloors);
    }

    public function test_drawn_lines_set_groups_branch_and_are_saved_with_layout(): void
    {
        $admin = User::factory()->admin()->create();
        $project = $this->houseWithLayout();
        $floor = $project->floors()->firstOrFail();

        // Владелец нарисовал группу 7: от щита к коробке (300 px), от коробки ветка к двум розеткам
        // (100 px), и двухклавишный выключатель со светильником на клавише «б».
        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/layout', [
            'devices' => [
                ['kind' => 'panel', 'x' => 0, 'y' => 0, 'group' => null],
                ['kind' => 'junction_box', 'x' => 0, 'y' => 300, 'group' => 7],
                ['kind' => 'socket', 'x' => 0, 'y' => 400, 'group' => 7],
                ['kind' => 'socket', 'x' => 100, 'y' => 300, 'group' => 7],
                ['kind' => 'switch_2', 'x' => 200, 'y' => 0, 'group' => 8],
                ['kind' => 'lamp', 'x' => 200, 'y' => 100, 'group' => 8, 'key' => 2],
                ['kind' => 'junction_box', 'x' => 500, 'y' => 500, 'group' => null],
            ],
            'routes' => [
                ['group' => 7, 'lines' => [[[0, 0], [0, 300]], [[0, 300], [0, 400]], [[0, 300], [100, 300]]]],
                ['group' => 8, 'lines' => [[[0, 0], [200, 0], [200, 100]]]],
            ],
        ])->assertOk();

        $calculation = app(DesignCalculator::class)->calculate($project->fresh() ?? $project);
        $numbers = array_map(fn (GroupResult $g): int => $g->number, $calculation->groups);
        // Только две группы: коробка без группы — не потребитель.
        $this->assertSame([7, 8], $numbers);
        $sockets = $calculation->groups[0];
        $this->assertCount(3, $sockets->routes[$floor->id]);
        // 1,5 в щите + опуски 2 розеток по 2 м + (300 + 100 + 100) px × 10 мм × 1,05.
        $this->assertEqualsWithDelta(10.75, $sockets->lengthM, 0.06);
        $this->assertSame(GroupKind::Sockets, $sockets->kind);
        $this->assertSame(GroupKind::Light, $calculation->groups[1]->kind);
        $this->assertSame(2, $floor->devices()->where('kind', 'lamp')->sole()->key_no);

        $works = array_map(fn (WorkLine $w): string => $w->name, $calculation->works);
        $this->assertContains('Установка распаечной коробки с расключением', $works);
        $this->assertContains('Установка выключателя двухклавишного', $works);

        // Прислали без routes — нарисованные линии остаются; с пустым списком — стираются.
        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/layout', ['devices' => [['kind' => 'panel', 'x' => 0, 'y' => 0]]])->assertOk();
        $this->assertSame(2, $floor->routes()->count());
        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/layout', ['devices' => [['kind' => 'panel', 'x' => 0, 'y' => 0]], 'routes' => []])->assertOk();
        $this->assertSame(0, $floor->routes()->count());
    }

    public function test_drawn_lines_are_validated(): void
    {
        $admin = User::factory()->admin()->create();
        $project = $this->houseWithLayout();
        $floor = $project->floors()->firstOrFail();

        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/layout', [
            'devices' => [['kind' => 'lamp', 'x' => 0, 'y' => 0, 'key' => 3]],
            'routes' => [
                ['group' => 0, 'lines' => [[[0, 0]]]],
                ['group' => 5, 'lines' => [[[0, 0], [-1, 99999]]]],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'devices.0.key', 'routes.0.group', 'routes.0.lines.0', 'routes.1.lines.0.1.0', 'routes.1.lines.0.1.1',
        ]);
    }

    public function test_manual_route_is_validated_and_admin_only(): void
    {
        $admin = User::factory()->admin()->create();
        $project = $this->houseWithLayout();
        $floor = $project->floors()->firstOrFail();

        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/routes/1', ['points' => [[0, 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('points');
        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/routes/1', ['points' => [[0, 0], [-5, 99999]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['points.1.0', 'points.1.1']);
        $this->actingAs(User::factory()->create())->putJson('/design-floors/'.$floor->id.'/routes/1', ['points' => [[0, 0], [10, 0]]])
            ->assertForbidden();
    }

    public function test_page_shows_calculation_and_sends_works_to_calculator(): void
    {
        $admin = User::factory()->admin()->create();
        Region::factory()->create(['code' => '12', 'name' => 'Республика Марий Эл']);
        $project = $this->houseWithLayout();
        $item = PriceItem::factory()->create([
            'section' => PriceSection::Electric,
            'name' => 'Установка подрозетника',
            'unit' => 'шт',
            'keywords' => 'подрозетник',
        ]);

        $this->actingAs($admin)->get('/design/'.$project->id)
            ->assertOk()
            ->assertSee('Расчёт')
            ->assertSee('АВДТ C16 1P+N 30 мА')
            ->assertSee('Установка подрозетника')
            ->assertSee('Передать в калькулятор');

        $response = $this->actingAs($admin)->post('/design/'.$project->id.'/estimate');

        $estimate = Estimate::query()->sole();
        $response->assertRedirect('/calculator/'.$estimate->id);
        $this->assertSame('Проект: '.$project->name, $estimate->name);
        $this->assertSame('12', $estimate->region_code);
        $this->assertSame($estimate->id, $project->fresh()?->estimate_id);
        $line = $estimate->lines()->where('name', 'Установка подрозетника')->sole();
        $this->assertSame(4000, $line->quantity_milli);
        $this->assertSame($item->id, $line->price_item_id);

        $this->actingAs($admin)->get('/design/'.$project->id)->assertSee('Открыть последний расчёт цены');
    }

    public function test_project_without_panel_is_not_sent_to_calculator(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();

        $this->actingAs($admin)->from('/design/'.$project->id)->post('/design/'.$project->id.'/estimate')
            ->assertRedirect('/design/'.$project->id)
            ->assertSessionHasErrors('calculation');
        $this->assertSame(0, Estimate::query()->count());
    }

    public function test_only_admins_send_to_calculator(): void
    {
        $project = $this->houseWithLayout();

        $this->actingAs(User::factory()->create())->post('/design/'.$project->id.'/estimate')->assertForbidden();
    }

    /**
     * @param  list<WorkLine>  $lines
     * @return array<string, float>
     */
    private function works(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $out[$line->name] = $line->quantity();
        }

        return $out;
    }
}
