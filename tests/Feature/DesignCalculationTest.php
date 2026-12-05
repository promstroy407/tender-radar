<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeviceKind;
use App\Enums\MountingMethod;
use App\Enums\PriceSection;
use App\Enums\StoveType;
use App\Enums\SupplyPhases;
use App\Models\DesignDevice;
use App\Models\DesignFloor;
use App\Models\DesignProject;
use App\Models\Estimate;
use App\Models\PriceItem;
use App\Models\Region;
use App\Models\User;
use App\Services\Design\Calculation\DesignCalculator;
use App\Services\Design\Calculation\GroupKind;
use App\Services\Design\Calculation\GroupResult;
use App\Services\Design\Calculation\WorkLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Этап 2 раздела «Проект»: расчёт по расстановке. Ожидаемые числа посчитаны
 * вручную по правилам DesignCalculator (масштаб 1 px = 10 мм).
 */
class DesignCalculationTest extends TestCase
{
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
        $this->assertSame(2.0, $works['Установка автоматического выключателя']);
        $this->assertSame(2.0, $works['Установка УЗО и дифавтоматов']);
        $this->assertSame(9.0, $works['Прокладка кабеля ВВГнг(А)-LS 3×1,5 на скобах по стене под штукатурку']);
        $this->assertSame(21.0, $works['Прокладка кабеля ВВГнг(А)-LS 3×2,5 на скобах по стене под штукатурку']);
        $this->assertSame(12.0, $works['Прокладка кабеля ВВГнг(А)-LS 3×6 открыто (ввод от ЩУ)']);
        $this->assertSame(4.0, $works['Установка подрозетника']);
        $this->assertSame(3.0, $works['Установка розетки с заземлением']);
        $this->assertSame(1.0, $works['Установка выключателя одноклавишного']);
        $this->assertSame(2.0, $works['Установка потолочного светильника']);
        $this->assertArrayNotHasKey('Штробление стен под кабель', $works);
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

        $floor->update(['scale_px' => null, 'scale_mm' => null]);
        $calc = app(DesignCalculator::class)->calculate($project->fresh() ?? $project);
        $this->assertStringContainsString('задайте масштаб', implode(' ', $calc->problems));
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

    public function test_pdf_page_is_chosen_on_upload(): void
    {
        Storage::fake('local');
        Process::fake(['*pdftoppm*' => Process::result('', '', 1)]);
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();

        $this->actingAs($admin)->from('/design/'.$project->id)->post('/design/'.$project->id.'/floors', [
            'name' => '1 этаж',
            'page' => '4',
            'plan' => UploadedFile::fake()->create('proekt.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('plan');

        Process::assertRan(function (PendingProcess $process): bool {
            $command = is_array($process->command) ? array_values($process->command) : [];
            $at = array_search('-f', $command, true);

            return is_int($at) && ($command[$at + 1] ?? null) === '4';
        });

        $this->actingAs($admin)->post('/design/'.$project->id.'/floors', [
            'name' => '1 этаж',
            'page' => '0',
            'plan' => UploadedFile::fake()->create('proekt.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('page');
    }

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
            'scale_px' => 100,
            'scale_mm' => 1000,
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
