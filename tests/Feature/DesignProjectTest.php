<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DeviceKind;
use App\Enums\MountingMethod;
use App\Enums\SupplyPhases;
use App\Models\DesignDevice;
use App\Models\DesignFloor;
use App\Models\DesignProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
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

    public function test_plan_image_is_uploaded_and_shown(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();

        $this->actingAs($admin)->post('/design/'.$project->id.'/floors', [
            'name' => '1 этаж',
            'plan' => UploadedFile::fake()->image('plan.png', 800, 600),
        ])->assertRedirect();

        $floor = DesignFloor::query()->sole();
        $this->assertSame(800, $floor->image_width);
        $this->assertSame(600, $floor->image_height);
        $this->assertSame(1, $floor->position);
        $this->assertFalse($floor->hasScale());
        Storage::disk('local')->assertExists($floor->image_path);
        $this->assertStringStartsWith('design/'.$project->id.'/', $floor->image_path);

        $this->actingAs($admin)->get('/design-floors/'.$floor->id.'/image')->assertOk();
        $this->actingAs($admin)->get('/design-floors/'.$floor->id)->assertOk()
            ->assertSee('Масштаб')->assertSee('Розетка')
            // Слаботочка выключена в проекте — её нет в палитре.
            ->assertDontSee('Камера видеонаблюдения');
    }

    public function test_low_current_kinds_appear_when_customer_wants_them(): void
    {
        $admin = User::factory()->admin()->create();
        $floor = DesignFloor::factory()->for(DesignProject::factory()->state(['low_current' => true]), 'project')->create();

        $this->actingAs($admin)->get('/design-floors/'.$floor->id)->assertOk()->assertSee('Камера видеонаблюдения');
    }

    public function test_broken_pdf_gives_clear_message(): void
    {
        Process::fake(['*pdftoppm*' => Process::result('', 'Syntax Error', 1)]);
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();

        $this->actingAs($admin)->from('/design/'.$project->id)->post('/design/'.$project->id.'/floors', [
            'name' => '1 этаж',
            'plan' => UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf'),
        ])->assertRedirect('/design/'.$project->id)->assertSessionHasErrors('plan');

        $this->assertSame(0, DesignFloor::query()->count());
    }

    public function test_plan_must_be_pdf_or_image(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();

        $this->actingAs($admin)->post('/design/'.$project->id.'/floors', [
            'name' => '1 этаж',
            'plan' => UploadedFile::fake()->create('plan.exe', 10),
        ])->assertSessionHasErrors('plan');
    }

    public function test_layout_is_saved_and_replaced(): void
    {
        $admin = User::factory()->admin()->create();
        $floor = DesignFloor::factory()->create(['image_width' => 1000, 'image_height' => 800]);
        DesignDevice::factory()->for($floor, 'floor')->count(3)->create();

        $this->actingAs($admin)->putJson('/design-floors/'.$floor->id.'/layout', [
            'scale_px' => 600,
            'scale_mm' => 6000,
            'devices' => [
                ['kind' => 'socket', 'x' => 100, 'y' => 200, 'group' => 5],
                ['kind' => 'lamp', 'x' => 1000, 'y' => 800, 'group' => null],
            ],
        ])->assertOk()->assertJson(['saved' => 2]);

        $floor->refresh();
        $this->assertSame(10.0, $floor->mmPerPixel());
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
            'scale_px' => 600,
            'devices' => [
                ['kind' => 'toaster', 'x' => 100, 'y' => 200],
                ['kind' => 'socket', 'x' => 1001, 'y' => -1, 'group' => 100],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'scale_mm', 'devices.0.kind', 'devices.1.x', 'devices.1.y', 'devices.1.group',
        ]);

        $this->actingAs(User::factory()->create())->putJson('/design-floors/'.$floor->id.'/layout', ['devices' => []])
            ->assertForbidden();
    }

    public function test_deleting_project_removes_plans(): void
    {
        $admin = User::factory()->admin()->create();
        $project = DesignProject::factory()->create();
        $this->actingAs($admin)->post('/design/'.$project->id.'/floors', [
            'name' => '1 этаж',
            'plan' => UploadedFile::fake()->image('plan.jpg', 300, 200),
        ]);
        $path = DesignFloor::query()->sole()->image_path;
        Storage::disk('local')->assertExists($path);

        $this->actingAs($admin)->delete('/design/'.$project->id)->assertRedirect('/design');

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, DesignProject::query()->count());
        $this->assertSame(0, DesignFloor::query()->count());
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
