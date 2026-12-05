<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeviceKind;
use App\Enums\MountingMethod;
use App\Enums\RoomKind;
use App\Enums\SupplyPhases;
use App\Models\DesignDevice;
use App\Models\DesignFloor;
use App\Models\DesignProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DesignProjectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_only_admins_see_projects(): void
    {
        $user = User::factory()->create();
        $project = DesignProject::factory()->create();

        $this->actingAs($user)->get('/design')->assertForbidden();
        $this->actingAs($user)->get('/design/'.$project->id)->assertForbidden();
        $this->actingAs($user)->post('/design', $this->projectForm())->assertForbidden();
        $this->actingAs($user)->get('/')->assertDontSee('Проекты');

        $this->actingAs(User::factory()->admin()->create())->get('/')->assertSee('Проекты');
    }

    public function test_admin_creates_project_with_three_phase_supply(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/design')->assertOk()->assertSee('Проектов пока нет');
        $this->actingAs($admin)->post('/design', $this->projectForm(['phases' => '3', 'mounting' => 'repair', 'allowed_power_kw' => '15.5']))
            ->assertRedirect();

        $project = DesignProject::query()->sole();
        $this->assertSame(SupplyPhases::Three, $project->phases);
        $this->assertSame(MountingMethod::Repair, $project->mounting);
        $this->assertSame(15_500, $project->allowed_power_w);
        $this->assertSame($admin->id, $project->user_id);
        $this->assertFalse($project->low_current);
    }

    public function test_project_form_is_validated(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/design', $this->projectForm([
            'name' => '',
            'phases' => '2',
            'stove' => 'wood',
            'allowed_power_kw' => '500',
            'customer' => str_repeat('я', 256),
        ]))->assertSessionHasErrors(['name', 'phases', 'stove', 'allowed_power_kw', 'customer']);

        $this->assertSame(0, DesignProject::query()->count());
    }

    public function test_floor_without_plan_is_a_house_rectangle(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();

        $this->actingAs($admin)->post('/design/'.$project->id.'/blank-floors', [
            'name' => '1 этаж',
            'length_mm' => '10250',
            'width_mm' => '7740',
        ])->assertRedirect();

        $floor = DesignFloor::query()->sole();
        // 1 px = 10 мм, поле 60 px: 1025 + 120 на 774 + 120.
        $this->assertSame(1145, $floor->image_width);
        $this->assertSame(894, $floor->image_height);
        $this->assertSame(60, $floor->frame_x);
        $this->assertSame(1025, $floor->frame_w);
        $this->assertSame(10.0, $floor->mmPerPixel());
        Storage::disk('local')->assertExists($floor->image_path);
        $this->assertStringStartsWith('design/'.$project->id.'/', $floor->image_path);

        $this->actingAs($admin)->get('/design-floors/'.$floor->id.'/image')->assertOk();
        $this->actingAs($admin)->get('/design-floors/'.$floor->id)->assertOk()
            ->assertSee('Рамка и размеры')->assertSee('Розетка')->assertSee('10 250 × 7 740 мм', false)
            // Слаботочка выключена в проекте — её нет в палитре.
            ->assertDontSee('Камера видеонаблюдения');
        $this->actingAs($admin)->get('/design/'.$project->id)->assertOk()
            ->assertSee('дом 10 250 × 7 740 мм', false)
            ->assertDontSee('план одного этажа картинкой');
    }

    public function test_low_current_kinds_appear_when_customer_wants_them(): void
    {
        $admin = User::factory()->admin()->create();
        $floor = DesignFloor::factory()->for(DesignProject::factory()->state(['low_current' => true]), 'project')->create();

        $this->actingAs($admin)->get('/design-floors/'.$floor->id)->assertOk()->assertSee('Камера видеонаблюдения');
    }

    public function test_house_size_is_validated(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();

        $this->actingAs($admin)->post('/design/'.$project->id.'/blank-floors', [
            'name' => '',
            'length_mm' => '10,25',
            'width_mm' => '7',
        ])->assertSessionHasErrors(['name', 'length_mm', 'width_mm']);

        $this->assertSame(0, DesignFloor::query()->count());
    }

    public function test_house_frame_crops_plan_and_moves_devices(): void
    {
        $admin = User::factory()->admin()->create();
        $floor = $this->floorWithImage(2000, 1000);
        $inside = DesignDevice::factory()->for($floor, 'floor')->create(['x' => 300, 'y' => 250]);
        $outside = DesignDevice::factory()->for($floor, 'floor')->create(['x' => 1800, 'y' => 900]);

        $this->actingAs($admin)->get('/design-floors/'.$floor->id)->assertOk()->assertSee('Обвести дом');

        $this->actingAs($admin)->put('/design-floors/'.$floor->id.'/frame', [
            'x' => 200, 'y' => 150, 'w' => 500, 'h' => 400,
            'length_mm' => 10000, 'width_mm' => 8000,
        ])->assertRedirect('/design-floors/'.$floor->id);

        $floor->refresh();
        // Поле — 8 % от 500 = 40 px: обрезка с (160, 110) до (740, 590).
        $this->assertSame(580, $floor->image_width);
        $this->assertSame(480, $floor->image_height);
        $this->assertSame(40, $floor->frame_x);
        $this->assertSame(40, $floor->frame_y);
        $this->assertSame(20.0, $floor->mmPerPixel());
        $this->assertSame([580, 480], array_slice(getimagesize(Storage::disk('local')->path($floor->image_path)) ?: [], 0, 2));
        $this->assertSame([140, 140], [$inside->fresh()?->x, $inside->fresh()?->y]);
        $this->assertNull($outside->fresh());
    }

    public function test_pdf_floor_is_cropped_without_typing_sizes(): void
    {
        $admin = User::factory()->admin()->create();
        $floor = $this->floorWithImage(2000, 1000);
        $floor->update(['drawing_scale' => 100, 'image_dpi' => 200]);

        $this->actingAs($admin)->get('/design-floors/'.$floor->id)->assertOk()
            ->assertSee('Обрезать лишнее')->assertSee('чертёж 1:100')->assertDontSee('Длина дома (слева направо)');

        $this->actingAs($admin)->put('/design-floors/'.$floor->id.'/frame', ['x' => 200, 'y' => 150, 'w' => 500, 'h' => 400])
            ->assertRedirect('/design-floors/'.$floor->id);

        $floor->refresh();
        $this->assertSame(580, $floor->image_width);
        // 500 px × 12,7 мм = 6350 мм; 400 px — 5080 мм; масштаб после обрезки тот же.
        $this->assertSame(6350, $floor->length_mm);
        $this->assertSame(5080, $floor->width_mm);
        $this->assertSame(12.7, $floor->mmPerPixel());

        $this->actingAs($admin)->put('/design-floors/'.$floor->id.'/drawing-scale', ['drawing_scale' => 50])
            ->assertRedirect('/design-floors/'.$floor->id);
        $this->assertSame(6.35, $floor->fresh()?->mmPerPixel());
        $this->actingAs($admin)->put('/design-floors/'.$floor->id.'/drawing-scale', ['drawing_scale' => 33])
            ->assertSessionHasErrors('drawing_scale');
    }

    public function test_house_frame_must_fit_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $floor = $this->floorWithImage(1000, 800);

        $this->actingAs($admin)->put('/design-floors/'.$floor->id.'/frame', [
            'x' => 900, 'y' => 0, 'w' => 500, 'h' => 10,
            'length_mm' => 500, 'width_mm' => '',
        ])->assertSessionHasErrors(['w', 'h', 'length_mm', 'width_mm']);

        $this->actingAs(User::factory()->create())->put('/design-floors/'.$floor->id.'/frame', [
            'x' => 0, 'y' => 0, 'w' => 500, 'h' => 500, 'length_mm' => 10000, 'width_mm' => 10000,
        ])->assertForbidden();
        $this->assertFalse($floor->fresh()?->hasScale());
    }

    public function test_layout_is_saved_and_replaced(): void
    {
        $admin = User::factory()->admin()->create();
        $floor = DesignFloor::factory()->create(['image_width' => 1000, 'image_height' => 800]);
        DesignDevice::factory()->for($floor, 'floor')->count(3)->create();

        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/layout', [
            'devices' => [
                ['kind' => 'socket', 'x' => 100, 'y' => 200, 'group' => 5],
                ['kind' => 'lamp', 'x' => 1000, 'y' => 800, 'group' => null],
            ],
            'rooms' => [['kind' => 'kitchen', 'x' => 10, 'y' => 20, 'w' => 300, 'h' => 200]],
        ])->assertOk()->assertJson(['saved' => 2]);
        $this->assertSame(RoomKind::Kitchen, $floor->rooms()->sole()->kind);
        $this->actingAs($admin)->get('/design-floors/'.$floor->id)->assertOk()->assertSee('Комната')->assertSee('"kind":"kitchen"', false);

        $floor->refresh();
        $this->assertSame(2, $floor->devices()->count());
        $first = $floor->devices()->orderBy('id')->firstOrFail();
        $last = $floor->devices()->orderByDesc('id')->firstOrFail();
        $this->assertSame(DeviceKind::Socket, $first->kind);
        $this->assertSame(5, $first->group_no);
        $this->assertNull($last->group_no);
    }

    public function test_layout_is_validated(): void
    {
        $admin = User::factory()->admin()->create();
        $floor = DesignFloor::factory()->create(['image_width' => 1000, 'image_height' => 800]);

        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/layout', [
            'devices' => [
                ['kind' => 'toaster', 'x' => 100, 'y' => 200],
                ['kind' => 'socket', 'x' => 1001, 'y' => -1, 'group' => 100],
            ],
            'rooms' => [['kind' => 'garage', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 10]],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'devices.0.kind', 'devices.1.x', 'devices.1.y', 'devices.1.group', 'rooms.0.kind', 'rooms.0.w',
        ]);

        $this->actingAs(User::factory()->create())->putJson('/design-floors/'.$floor->id.'/layout', ['devices' => []])
            ->assertForbidden();
    }

    public function test_deleting_project_removes_plans(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();
        $this->actingAs($admin)->post('/design/'.$project->id.'/blank-floors', [
            'name' => '1 этаж',
            'length_mm' => 9000,
            'width_mm' => 6000,
        ]);
        $path = DesignFloor::query()->sole()->image_path;
        Storage::disk('local')->assertExists($path);

        $this->actingAs($admin)->delete('/design/'.$project->id)->assertRedirect('/design');

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, DesignProject::query()->count());
        $this->assertSame(0, DesignFloor::query()->count());
    }

    /**
     * Этаж с настоящей картинкой плана на диске, ещё без рамки.
     *
     * @param  positive-int  $width
     * @param  positive-int  $height
     */
    private function floorWithImage(int $width, int $height): DesignFloor
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);
        Storage::disk('local')->put('design/test/plan.png', (string) ob_get_clean());

        return DesignFloor::factory()->create(['image_path' => 'design/test/plan.png', 'image_width' => $width, 'image_height' => $height]);
    }

    /**
     * @param  array<string, string>  $override
     * @return array<string, string>
     */
    private function projectForm(array $override = []): array
    {
        return $override + [
            'name' => 'Дом Иванова, Семёновка',
            'customer' => 'Иванов И. И.',
            'object_type' => 'house',
            'mounting' => 'new',
            'stove' => 'gas',
            'phases' => '1',
            'allowed_power_kw' => '15',
        ];
    }
}
