<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\DeviceKind;
use App\Enums\MountingMethod;
use App\Enums\ObjectType;
use App\Enums\RoomKind;
use App\Enums\StoveType;
use App\Enums\SupplyPhases;
use App\Http\Requests\DesignBlankFloorRequest;
use App\Http\Requests\DesignDocumentFloorRequest;
use App\Http\Requests\DesignDocumentRequest;
use App\Http\Requests\DesignDrawingScaleRequest;
use App\Http\Requests\DesignFrameRequest;
use App\Http\Requests\DesignLayoutRequest;
use App\Http\Requests\DesignProjectRequest;
use App\Http\Requests\DesignRouteRequest;
use App\Models\DesignDevice;
use App\Models\DesignDocument;
use App\Models\DesignFloor;
use App\Models\DesignProject;
use App\Models\DesignRoom;
use App\Models\User;
use App\Services\Design\Calculation\DesignCalculator;
use App\Services\Design\Calculation\GroupColors;
use App\Services\Design\DesignEstimateExporter;
use App\Services\Design\DesignProjectService;
use App\Services\Design\PlanImageException;
use App\Services\Design\Sheets\ProjectSheets;
use App\Services\Materials\ProjectMaterials;
use App\Services\MoneyFormatter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Раздел «Проект»: загрузили планы, расставили оборудование мышкой — дальше расчёт.
 */
class DesignProjectController extends Controller
{
    public function __construct(
        private readonly DesignProjectService $projects,
        private readonly DesignCalculator $calculator,
        private readonly DesignEstimateExporter $exporter,
        private readonly ProjectMaterials $materials,
        private readonly MoneyFormatter $money,
        private readonly GroupColors $colors,
        private readonly ProjectSheets $sheets,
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
        $project->load(['floors.devices', 'estimate', 'documents']);

        $calculation = $this->calculator->calculate($project);

        return view('design.show', [
            'project' => $project,
            'counts' => $this->projects->deviceCounts($project),
            'calculation' => $calculation,
            'colors' => $this->colors,
            'materials' => $calculation->materials === [] ? null : $this->materials->estimate($calculation->materials),
            'money' => $this->money,
        ]);
    }

    /** «Передать в калькулятор»: объёмы работ проекта — новым расчётом по прайсу. */
    public function toEstimate(Request $request, DesignProject $project): RedirectResponse
    {
        $calculation = $this->calculator->calculate($project);
        if ($calculation->hasProblems() || $calculation->works === []) {
            return back()->withErrors(['calculation' => 'Расчёт пока не готов: '.implode(' ', $calculation->problems)]);
        }

        $estimate = $this->exporter->export($project, $calculation, $this->user($request));

        return redirect()->route('calculator.show', $estimate)->with('status', 'Объёмы проекта переданы в калькулятор — цены подставлены из прайса.');
    }

    /** Этаж без плана: чистый лист с прямоугольником дома. */
    public function addBlankFloor(DesignBlankFloorRequest $request, DesignProject $project): RedirectResponse
    {
        $floor = $this->projects->addBlankFloor($project, $request->floorName(), $request->lengthMm(), $request->widthMm());

        return redirect()->route('design.floors.edit', $floor)->with('status', 'Этаж «'.$floor->name.'» создан без плана — расставляйте оборудование внутри прямоугольника дома.');
    }

    /** Листы проекта ЭОМ в PDF: общие данные, расчёт, схема щита, планы с трассами, спецификация. */
    public function sheets(DesignProject $project): Response|RedirectResponse
    {
        try {
            $pdf = $this->sheets->pdf($project);
        } catch (PlanImageException $e) {
            return redirect()->to(route('design.show', $project).'#raschet')->withErrors(['calculation' => $e->getMessage()]);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $this->sheets->fileName($project), 'project.pdf'),
        ]);
    }

    /** Трасса группы, проведённая вручную: длина кабеля дальше считается по ней. */
    public function saveRoute(DesignRouteRequest $request, DesignFloor $floor, int $group): JsonResponse
    {
        $this->projects->saveRoute($floor, $group, $request->points());

        return response()->json(['saved' => count($request->points())]);
    }

    public function resetRoute(DesignFloor $floor, int $group): JsonResponse
    {
        $this->projects->resetRoute($floor, $group);

        return response()->json(['reset' => true]);
    }

    /** Масштаб чертежа, если лист не 1:100 (редкость: по умолчанию его не трогают). */
    public function drawingScale(DesignDrawingScaleRequest $request, DesignFloor $floor): RedirectResponse
    {
        $this->projects->setDrawingScale($floor, $request->drawingScale());

        return redirect()->route('design.floors.edit', $floor)->with('status', 'Масштаб чертежа: 1:'.$request->drawingScale().'.');
    }

    /** Рамка вокруг дома: план обрезается по рамке; у плана без масштаба — ещё и размеры дома. */
    public function frameFloor(DesignFrameRequest $request, DesignFloor $floor): RedirectResponse
    {
        $frame = $request->frame();
        try {
            $removed = $this->projects->frameFloor($floor, $frame['x'], $frame['y'], $frame['w'], $frame['h'], $request->optionalLengthMm(), $request->optionalWidthMm());
        } catch (PlanImageException $e) {
            return back()->withErrors(['frame' => $e->getMessage()]);
        }

        $status = 'План обрезан по рамке. Расставляйте оборудование.';
        if ($removed > 0) {
            $status .= ' Убрано устройств за рамкой: '.$removed.'.';
        }

        return redirect()->route('design.floors.edit', $floor)->with('status', $status);
    }

    /** PDF проекта целиком: сохраняем и показываем страницы — какая из них какой этаж. */
    public function addDocument(DesignDocumentRequest $request, DesignProject $project): RedirectResponse
    {
        try {
            $document = $this->projects->addDocument($project, $request->document());
        } catch (PlanImageException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return redirect()->to(route('design.show', $project).'#doc-'.$document->id)
            ->with('status', 'Файл загружен: страниц — '.$document->pages.'. Выберите страницу с планом этажа.');
    }

    public function documentPage(DesignDocument $document, int $page): BinaryFileResponse
    {
        abort_unless($page >= 1 && $page <= $document->pages, 404);

        return response()->file($this->projects->thumbnailPath($document, $page), ['Cache-Control' => 'private, max-age=86400']);
    }

    public function floorFromDocument(DesignDocumentFloorRequest $request, DesignDocument $document): RedirectResponse
    {
        try {
            $floor = $this->projects->floorFromDocument($document, $request->page(), $request->floorName());
        } catch (PlanImageException $e) {
            return back()->withErrors(['page' => $e->getMessage()]);
        }

        return redirect()->route('design.floors.edit', $floor)->with('status', 'Этаж «'.$floor->name.'» создан со страницы '.$request->page().'. Если на листе несколько планов — «Обрезать лишнее»; дальше расставляйте оборудование.');
    }

    public function destroyDocument(DesignDocument $document): RedirectResponse
    {
        $project = $document->project;
        $this->projects->deleteDocument($document);

        return redirect()->route('design.show', $project)->with('status', 'Файл удалён. Этажи, сделанные из него, остались.');
    }

    public function editFloor(DesignFloor $floor): View
    {
        $floor->load(['project', 'devices', 'rooms']);

        // Трассы групп этого этажа по последней сохранённой расстановке — рисуются поверх плана.
        $calculation = $this->calculator->calculate($floor->project);
        $routes = [];
        foreach ($calculation->groups as $group) {
            if (isset($group->routes[$floor->id])) {
                $routes[] = [
                    'group' => $group->number,
                    'color' => $this->colors->route($group),
                    'lines' => $group->routes[$floor->id],
                    'manual' => in_array($floor->id, $group->manualRouteFloors, true),
                ];
            }
        }

        return view('design.floor', [
            'floor' => $floor,
            'routes' => $routes,
            'groupColors' => GroupColors::COLORS,
            'kinds' => array_values(array_filter(
                DeviceKind::cases(),
                fn (DeviceKind $kind): bool => ! $kind->isLowCurrent() || $floor->project->low_current,
            )),
            'devices' => $floor->devices->map(fn (DesignDevice $device): array => [
                'kind' => $device->kind->value,
                'x' => $device->x,
                'y' => $device->y,
                'group' => $device->group_no,
                'key' => $device->key_no,
            ])->values()->all(),
            'rooms' => $floor->rooms->map(fn (DesignRoom $room): array => [
                'kind' => $room->kind->value, 'x' => $room->x, 'y' => $room->y, 'w' => $room->w, 'h' => $room->h,
            ])->values()->all(),
            'roomKinds' => RoomKind::cases(),
        ]);
    }

    public function saveLayout(DesignLayoutRequest $request, DesignFloor $floor): JsonResponse
    {
        $this->projects->saveLayout($floor, $request->devices(), $request->rooms(), $request->routes());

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
