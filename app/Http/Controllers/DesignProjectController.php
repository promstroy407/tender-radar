<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\DeviceKind;
use App\Enums\MountingMethod;
use App\Enums\ObjectType;
use App\Enums\StoveType;
use App\Enums\SupplyPhases;
use App\Http\Requests\DesignFloorRequest;
use App\Http\Requests\DesignLayoutRequest;
use App\Http\Requests\DesignProjectRequest;
use App\Models\DesignDevice;
use App\Models\DesignFloor;
use App\Models\DesignProject;
use App\Models\User;
use App\Services\Design\DesignProjectService;
use App\Services\Design\PlanImageException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Раздел «Проект»: загрузили планы, расставили оборудование мышкой — дальше расчёт.
 */
class DesignProjectController extends Controller
{
    public function __construct(
        private readonly DesignProjectService $projects,
    ) {}

    public function index(): View
    {
        return view('design.index', [
            'projects' => DesignProject::query()->withCount('floors')->latest()->get(),
            'objectTypes' => ObjectType::cases(),
            'mountings' => MountingMethod::cases(),
            'stoves' => StoveType::cases(),
            'phases' => SupplyPhases::cases(),
        ]);
    }

    public function store(DesignProjectRequest $request): RedirectResponse
    {
        $project = $this->projects->create($request->projectData(), $this->user($request));

        return redirect()->route('design.show', $project)->with('status', 'Проект создан — загрузите план первого этажа.');
    }

    public function show(DesignProject $project): View
    {
        $project->load(['floors.devices']);

        return view('design.show', [
            'project' => $project,
            'counts' => $this->projects->deviceCounts($project),
        ]);
    }

    public function addFloor(DesignFloorRequest $request, DesignProject $project): RedirectResponse
    {
        try {
            $floor = $this->projects->addFloor($project, $request->floorName(), $request->plan());
        } catch (PlanImageException $e) {
            return back()->withErrors(['plan' => $e->getMessage()])->withInput();
        }

        return redirect()->route('design.floors.edit', $floor)->with('status', 'План загружен. Сначала задайте масштаб.');
    }

    public function editFloor(DesignFloor $floor): View
    {
        $floor->load(['project', 'devices']);

        return view('design.floor', [
            'floor' => $floor,
            'kinds' => array_values(array_filter(
                DeviceKind::cases(),
                fn (DeviceKind $kind): bool => ! $kind->isLowCurrent() || $floor->project->low_current,
            )),
            'devices' => $floor->devices->map(fn (DesignDevice $device): array => [
                'kind' => $device->kind->value,
                'x' => $device->x,
                'y' => $device->y,
                'group' => $device->group_no,
            ])->values()->all(),
        ]);
    }

    public function saveLayout(DesignLayoutRequest $request, DesignFloor $floor): JsonResponse
    {
        $this->projects->saveLayout($floor, $request->scalePx(), $request->scaleMm(), $request->devices());

        return response()->json(['saved' => count($request->devices())]);
    }

    public function image(DesignFloor $floor): BinaryFileResponse
    {

        return response()->file($this->projects->imagePath($floor), ['Cache-Control' => 'private, max-age=86400']);
    }

    public function destroyFloor(DesignFloor $floor): RedirectResponse
    {
        $project = $floor->project;
        $this->projects->deleteFloor($floor);

        return redirect()->route('design.show', $project)->with('status', 'Этаж удалён.');
    }

    public function destroy(DesignProject $project): RedirectResponse
    {
        $this->projects->delete($project);

        return redirect()->route('design')->with('status', 'Проект удалён.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
