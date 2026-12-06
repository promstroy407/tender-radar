<?php

declare(strict_types=1);

namespace App\Services\Design\Calculation;

use App\Enums\DeviceKind;
use App\Enums\MountingMethod;
use App\Enums\RoomKind;
use App\Enums\StoveType;
use App\Enums\SupplyPhases;
use App\Models\DesignDevice;
use App\Models\DesignFloor;
use App\Models\DesignProject;
use App\Models\DesignRoom;
use App\Models\DesignRoute;

/**
 * Расчёт проекта по расстановке (этап 2 раздела «Проект»): группы, нагрузки,
 * автоматы, сечения, длины кабелей, потери напряжения, фазы, щит и ведомость
 * объёмов работ для калькулятора. Ничего не сохраняет — считается заново.
 *
 * Нормы:
 * - СП 256.1325800.2016, табл. 7.1 — расчётная нагрузка квартиры/дома (1–5 квартир):
 *   с газовой плитой 4,5 кВт, с электрической 10 кВт; п. 7.1.12 — cos φ 0,96 и 0,98;
 *   п. 8.23 — потеря напряжения от ВРУ: до светильников ≤ 3 %, до прочих ≤ 4 %.
 * - ПУЭ, табл. 1.3.6 — допустимые длительные токи медных кабелей; п. 3.1.11 —
 *   ток кабеля ≥ номинала автомата; п. 7.1.79 — розеточные линии через УЗО 30 мА.
 */
class DesignCalculator
{
    /**
     * Напряжение сети, как принято у владельца (05.12): 220/380 В. По ГОСТ 29322-2014
     * номинал 230/400 — от 220/380 ток и потеря напряжения выходят чуть больше, с запасом.
     */
    private const float VOLTAGE = 220.0;

    private const float LINE_VOLTAGE = 380.0;

    /** Удельное сопротивление меди с учётом нагрева, Ом·мм²/м (принято). */
    private const float RHO = 0.0225;

    /** ПУЭ табл. 1.3.6, медь, А. */
    private const array ALLOWED_CURRENT = ['1.5' => 19, '2.5' => 27, '4' => 38, '6' => 50, '10' => 70, '16' => 90, '25' => 115];

    /** @var list<int> */
    private const array BREAKERS = [10, 16, 20, 25, 32, 40, 50, 63];

    /** @var list<int> */
    private const array PANEL_SIZES = [12, 24, 36, 48, 72];

    // Допущения (показываются на странице рядом с расчётом).
    private const float LAMP_KW = 0.06;

    private const float SOCKET_KW = 0.4;

    private const float SOCKET_GROUP_MAX_KW = 2.0;

    private const float DEDICATED_SOCKET_KW = 2.2;

    private const float POWER_OUTLET_KW = 2.0;

    private const float STOVE_KW = 7.0;

    private const float ROUTE_MARGIN = 1.15;

    /** Запас к трассе, проведённой вручную: обходы и подъёмы, которых на плане не видно. */
    private const float MANUAL_ROUTE_MARGIN = 1.05;

    private const float FLOOR_HEIGHT_M = 3.0;

    private const float PANEL_TAIL_M = 1.5;

    private const float INPUT_LENGTH_M = 10.0;

    private const float PANEL_RESERVE = 0.2;

    /** Шаг крепления кабеля к стене под штукатурку, м. */
    private const float CLIP_STEP_M = 0.4;

    /** Автогруппа розеток — не больше 6 соседних розеток (как в ручном проекте 03.12). */
    private const int SOCKETS_PER_GROUP = 6;

    /** Автогруппа света — не больше 20 точек (светильники и выключатели). */
    private const int LIGHT_POINTS_PER_GROUP = 20;

    /** С этого числа светильников на этаже свет — минимум двумя группами (владелец 05.12.2026). */
    private const int LIGHTS_FOR_TWO_GROUPS = 4;

    /**
     * Сколько кабеля спускается по стене к устройству от трассы, м.
     *
     * @var array<string, float>
     */
    private const array DROP_M = [
        'socket' => 2.0, 'socket_ip44' => 2.0, 'power_outlet' => 2.0, 'stove' => 2.0,
        'switch' => 1.5, 'switch_2' => 1.5, 'lamp' => 0.5, 'lamp_outdoor' => 1.0,
    ];

    public function calculate(DesignProject $project): ProjectCalculation
    {
        $project->loadMissing(['floors.devices', 'floors.rooms', 'floors.routes']);
        $floors = $project->floors->values();
        $threePhaseSupply = $project->phases === SupplyPhases::Three;
        $problems = [];

        $panel = null;
        $panelFloor = null;
        foreach ($floors as $floor) {
            foreach ($floor->devices as $device) {
                if ($device->kind === DeviceKind::Panel) {
                    $panel = $device;
                    $panelFloor = $floor;
                    break 2;
                }
            }
        }

        if ($floors->isEmpty()) {
            $problems[] = 'Загрузите план хотя бы одного этажа.';
        } elseif ($panel === null || $panelFloor === null) {
            $problems[] = 'Поставьте на план щит (ЩР) — от него считаются длины кабелей.';
        }
        foreach ($floors as $floor) {
            if (! $floor->hasScale() && $this->powerDevices($floor) !== []) {
                $problems[] = 'Этаж «'.$floor->name.'»: обведите дом рамкой и впишите его длину и ширину — без них не посчитать метры кабеля.';
            }
        }

        $design = $this->designLoad($project);
        $allowedKw = $project->allowed_power_w / 1000;
        $designCurrent = $this->current($design['kw'], $design['cos'], $threePhaseSupply);
        $inputA = $this->breakerFor($allowedKw > 0 ? $this->current($allowedKw, 1.0, $threePhaseSupply) : $designCurrent, 25);
        $inputSection = $this->sectionFor($inputA, 6.0);
        $inputCores = $threePhaseSupply ? 5 : 3;
        $inputDrop = $this->drop(self::INPUT_LENGTH_M, $designCurrent, $inputSection, $threePhaseSupply);

        $groups = [];
        if ($problems === [] && $panel !== null && $panelFloor !== null) {
            $groups = $this->groups(array_values($floors->all()), $panel, $panelFloor, $inputDrop, $threePhaseSupply);
        }

        $phaseLoads = [];
        if ($threePhaseSupply && $groups !== []) {
            ['groups' => $groups, 'loads' => $phaseLoads] = $this->balancePhases($groups);
        }

        $modules = ($threePhaseSupply ? 4 : 2);
        foreach ($groups as $group) {
            $modules += $group->modules();
        }
        $modules = (int) ceil($modules * (1 + self::PANEL_RESERVE));
        $panelSize = self::PANEL_SIZES[count(self::PANEL_SIZES) - 1];
        foreach (self::PANEL_SIZES as $size) {
            if ($size >= $modules) {
                $panelSize = $size;
                break;
            }
        }

        $installed = 0.0;
        foreach ($groups as $group) {
            $installed += $group->powerKw;
        }

        $inputCable = 'ВВГнг(А)-LS '.$inputCores.'×'.$this->sectionLabel($inputSection);

        return new ProjectCalculation(
            installedKw: round($installed, 2),
            designKw: $design['kw'],
            designCos: $design['cos'],
            designNorm: $design['norm'],
            designCurrentA: round($designCurrent, 1),
            allowedKw: $allowedKw,
            inputBreaker: 'C'.$inputA.' '.($threePhaseSupply ? '3P' : '2P'),
            inputBreakerA: $inputA,
            inputCable: $inputCable,
            inputDropPercent: round($inputDrop, 2),
            groups: $groups,
            phaseLoadsKw: $phaseLoads,
            panelModules: $modules,
            panelSize: $panelSize,
            panelSizeLabel: $this->modules($panelSize),
            works: $problems === [] ? $this->works($project, $groups, $panelSize, $inputCable) : [],
            materials: $problems === [] ? $this->materials($project, $groups, $panelSize, $inputA, $inputCores, $inputSection) : [],
            problems: $problems,
            assumptions: $this->assumptions(),
        );
    }

    /**
     * Расчётная нагрузка по СП 256, табл. 7.1 (1–5 квартир; дом 55–300 м² — по ней же, прим. 11).
     *
     * @return array{kw: float, cos: float, norm: string}
     */
    private function designLoad(DesignProject $project): array
    {
        return $project->stove === StoveType::Electric
            ? ['kw' => 10.0, 'cos' => 0.98, 'norm' => 'СП 256.1325800.2016, табл. 7.1: электроплита — 10 кВт, cos φ 0,98 (п. 7.1.12)']
            : ['kw' => 4.5, 'cos' => 0.96, 'norm' => 'СП 256.1325800.2016, табл. 7.1: газовая плита — 4,5 кВт, cos φ 0,96 (п. 7.1.12)'];
    }

    /**
     * Устройства, которые питаются от щита (без щита, стояков и слаботочки).
     *
     * @return list<DesignDevice>
     */
    private function powerDevices(DesignFloor $floor): array
    {
        // По порядку расстановки: от него зависят номера автоматических групп.
        // Распаечная коробка — не потребитель: в группе она только если стоит на её трассе (номер группы есть).
        return array_values($floor->devices->sortBy('id')->filter(
            fn (DesignDevice $device): bool => ! in_array($device->kind, [DeviceKind::Panel, DeviceKind::Riser], true)
                && ! $device->kind->isLowCurrent()
                && ($device->kind !== DeviceKind::JunctionBox || $device->group_no !== null),
        )->all());
    }

    /**
     * Собирает группы: номер группы из расстановки; без номера — автоматически
     * (свет этажа, розетки этажа по 6 соседних, наружный свет, каждый силовой вывод и
     * розетка IP44 отдельно).
     *
     * @param  list<DesignFloor>  $floors
     * @return list<GroupResult>
     */
    private function groups(array $floors, DesignDevice $panel, DesignFloor $panelFloor, float $inputDrop, bool $threePhaseSupply): array
    {
        /** @var array<string, array{number: int|null, title: string, auto: bool, items: list<array{0: DesignFloor, 1: DesignDevice}>}> $buckets */
        $buckets = [];
        foreach ($floors as $floor) {
            foreach ($this->powerDevices($floor) as $device) {
                if ($device->group_no !== null) {
                    $key = 'g'.$device->group_no;
                    $buckets[$key] ??= ['number' => $device->group_no, 'title' => '', 'auto' => false, 'items' => []];
                } else {
                    [$key, $title] = match ($device->kind) {
                        DeviceKind::Lamp, DeviceKind::Switch, DeviceKind::Switch2 => $this->lightBucket($floor, $device),
                        DeviceKind::LampOutdoor => ['outdoor', 'Наружное освещение'],
                        DeviceKind::Socket, DeviceKind::SocketIp44 => $this->socketBucket($floor, $device),
                        DeviceKind::Stove => ['dev-'.$device->id, 'Электроплита'],
                        default => ['dev-'.$device->id, 'Силовой вывод: '.$floor->name],
                    };
                    $buckets[$key] ??= ['number' => null, 'title' => $title, 'auto' => true, 'items' => []];
                }
                $buckets[$key]['items'][] = [$floor, $device];
            }
        }

        $buckets = $this->splitAutoBuckets($buckets, $panel, $panelFloor);

        $next = 0;
        foreach ($buckets as $bucket) {
            $next = max($next, (int) $bucket['number']);
        }

        $results = [];
        foreach ($buckets as $bucket) {
            $number = $bucket['number'] ?? ++$next;
            $results[] = $this->group($number, $bucket['title'], $bucket['auto'], $bucket['items'], $panel, $panelFloor, $floors, $inputDrop, $threePhaseSupply);
        }
        usort($results, fn (GroupResult $a, GroupResult $b): int => $a->number <=> $b->number);

        return $results;
    }

    /**
     * Большие автогруппы делятся на части: точки идут по трассе от щита (стояка) к ближайшей,
     * и каждые 6 розеток (20 точек света) подряд — отдельная группа, т. е. соседние вместе.
     *
     * @param  array<string, array{number: int|null, title: string, auto: bool, items: list<array{0: DesignFloor, 1: DesignDevice}>}>  $buckets
     * @return array<string, array{number: int|null, title: string, auto: bool, items: list<array{0: DesignFloor, 1: DesignDevice}>}>
     */
    private function splitAutoBuckets(array $buckets, DesignDevice $panel, DesignFloor $panelFloor): array
    {
        $result = [];
        $lightZones = [];
        foreach (array_keys($buckets) as $key) {
            if (preg_match('/^light-(\d+)-/', $key, $m) === 1) {
                $lightZones[$m[1]] = ($lightZones[$m[1]] ?? 0) + 1;
            }
        }
        foreach ($buckets as $key => $bucket) {
            $count = count($bucket['items']);
            $lamps = count(array_filter($bucket['items'], fn (array $item): bool => $item[1]->kind === DeviceKind::Lamp));
            // На сколько групп делить: кухня — на 3, остальное — по 6 розеток (20 точек света), поровну.
            $parts = match (true) {
                ! $bucket['auto'] => 1,
                str_starts_with($key, 'kitchen-') => min((int) RoomKind::Kitchen->socketGroups(), $count),
                str_starts_with($key, 'sockets-') => (int) ceil($count / self::SOCKETS_PER_GROUP),
                // ПУЭ 6.2.2: не больше 20 точек на группу; одна зона света на этаже при 4+ светильниках — на две группы.
                str_starts_with($key, 'light-') => max(
                    (int) ceil($count / self::LIGHT_POINTS_PER_GROUP),
                    preg_match('/^light-(\d+)-/', $key, $m) === 1 && ($lightZones[$m[1]] ?? 0) === 1 && $lamps >= self::LIGHTS_FOR_TWO_GROUPS ? 2 : 1,
                ),
                default => 1,
            };
            if ($parts <= 1) {
                $result[$key] = $bucket;

                continue;
            }
            $size = max(1, (int) ceil($count / $parts));
            $floor = $bucket['items'][0][0];
            $start = $floor->id === $panelFloor->id ? [$panel->x, $panel->y] : ($this->riser($floor) ?? [$panel->x, $panel->y]);
            $ordered = $this->routeOrder(array_map(fn (array $item): DesignDevice => $item[1], $bucket['items']), $start);
            $chunks = array_chunk($ordered, $size);
            foreach ($chunks as $i => $chunk) {
                $result[$key.'-'.$i] = [
                    'number' => null,
                    'title' => $bucket['title'].' ('.($i + 1).' из '.count($chunks).')',
                    'auto' => true,
                    'items' => array_map(fn (DesignDevice $device): array => [$floor, $device], $chunk),
                ];
            }
        }

        return $result;
    }

    /**
     * Зона освещения: свет и розетки — разными линиями (СП 256.1325800.2016, п. 10.2); свет жилых
     * комнат (гостиная, спальни, кабинет) — отдельно от кухни, прихожей и санузла. Без комнат — весь
     * свет этажа одной зоной, она потом делится на две группы.
     *
     * @return array{0: string, 1: string}
     */
    private function lightBucket(DesignFloor $floor, DesignDevice $device): array
    {
        $room = $floor->rooms->first(fn (DesignRoom $room): bool => $room->contains($device->x, $device->y));
        if ($room === null) {
            return $floor->rooms->isEmpty()
                ? ['light-'.$floor->id.'-all', 'Освещение: '.$floor->name]
                : ['light-'.$floor->id.'-service', 'Освещение: кухня, прихожая, санузел, '.$floor->name];
        }

        return in_array($room->kind, [RoomKind::Living, RoomKind::Bedroom, RoomKind::Office], true)
            ? ['light-'.$floor->id.'-living', 'Освещение: жилые комнаты, '.$floor->name]
            : ['light-'.$floor->id.'-service', 'Освещение: кухня, прихожая, санузел, '.$floor->name];
    }

    /**
     * Розеточная автогруппа по комнате (владелец 05.12): кухня — своя (потом делится на 3),
     * санузел, спальня, кабинет — каждая комната своя, гостиная с прихожей — одна на этаж.
     * Вне размеченных комнат: розетки — по соседству, розетка IP44 — своей линией.
     *
     * @return array{0: string, 1: string}
     */
    private function socketBucket(DesignFloor $floor, DesignDevice $device): array
    {
        $room = $floor->rooms->first(fn (DesignRoom $room): bool => $room->contains($device->x, $device->y));
        $kind = $room?->kind;
        if ($room === null || $kind === null || $kind->socketGroups() === null) {
            return $device->kind === DeviceKind::SocketIp44
                ? ['dev-'.$device->id, 'Розетка IP44: '.$floor->name]
                : ['sockets-'.$floor->id, 'Розетки: '.$floor->name];
        }

        return match ($kind) {
            RoomKind::Kitchen => ['kitchen-'.$room->id, 'Розетки: кухня, '.$floor->name],
            RoomKind::Living, RoomKind::Hall => ['livinghall-'.$floor->id, 'Розетки: гостиная и прихожая, '.$floor->name],
            default => ['room-'.$room->id, 'Розетки: '.mb_strtolower($kind->label()).', '.$floor->name],
        };
    }

    /**
     * Порядок обхода: от начала к ближайшей точке под прямыми углами, от неё — к следующей.
     *
     * @param  list<DesignDevice>  $devices
     * @param  array{0: int, 1: int}  $start
     * @return list<DesignDevice>
     */
    private function routeOrder(array $devices, array $start): array
    {
        $ordered = [];
        $point = $start;
        $left = $devices;
        while ($left !== []) {
            $best = 0;
            $bestDistance = PHP_INT_MAX;
            foreach ($left as $i => $device) {
                $distance = $this->manhattan($point, [$device->x, $device->y]);
                if ($distance < $bestDistance) {
                    $best = $i;
                    $bestDistance = $distance;
                }
            }
            $ordered[] = $left[$best];
            $point = [$left[$best]->x, $left[$best]->y];
            array_splice($left, $best, 1);
        }

        return $ordered;
    }

    /**
     * @param  list<array{0: DesignFloor, 1: DesignDevice}>  $items
     * @param  list<DesignFloor>  $floors
     */
    private function group(int $number, string $title, bool $auto, array $items, DesignDevice $panel, DesignFloor $panelFloor, array $floors, float $inputDrop, bool $threePhaseSupply): GroupResult
    {
        $warnings = [];
        $counts = [];
        $byKind = [];
        foreach ($items as [, $device]) {
            $counts[$device->kind->label()] = ($counts[$device->kind->label()] ?? 0) + 1;
            $byKind[$device->kind->value] = ($byKind[$device->kind->value] ?? 0) + 1;
        }

        $lights = ($byKind['lamp'] ?? 0) + ($byKind['lamp_outdoor'] ?? 0);
        $switches = ($byKind['switch'] ?? 0) + ($byKind['switch_2'] ?? 0);
        $sockets = ($byKind['socket'] ?? 0) + ($byKind['socket_ip44'] ?? 0);
        $outlets = $byKind['power_outlet'] ?? 0;
        $stoves = $byKind['stove'] ?? 0;

        $kind = match (true) {
            $stoves > 0 => GroupKind::Stove,
            $sockets + $outlets === 0 => GroupKind::Light,
            default => GroupKind::Sockets,
        };
        if ($lights + $switches > 0 && $kind !== GroupKind::Light) {
            $warnings[] = 'В одной группе свет и розетки — посчитано как розеточная линия. Лучше развести.';
        }
        if ($kind === GroupKind::Light && $lights === 0) {
            $warnings[] = 'В группе только выключатели — добавьте светильники.';
        }

        $power = $lights * self::LAMP_KW + $outlets * self::POWER_OUTLET_KW + $stoves * self::STOVE_KW;
        if ($sockets === 1 && $outlets + $stoves === 0) {
            $power += self::DEDICATED_SOCKET_KW;
        } elseif ($sockets > 0) {
            $power += min($sockets * self::SOCKET_KW, self::SOCKET_GROUP_MAX_KW);
        }
        $cos = $kind === GroupKind::Stove ? 1.0 : 0.95;
        $threePhase = $kind === GroupKind::Stove && $threePhaseSupply;
        $current = $this->current($power, $cos, $threePhase);
        $breakerA = $this->breakerFor($current, $kind->minBreakerA());
        $section = $this->sectionFor($breakerA, $kind->minSectionMm2());

        [$length, $lengthWarnings, $routes, $manual] = $this->length($number, $items, $panel, $panelFloor, $floors);
        $warnings = [...$warnings, ...$lengthWarnings];

        $drop = $this->drop($length, $current, $section, $threePhase);
        while ($drop + $inputDrop > $kind->dropLimitPercent() && ($bigger = $this->nextSection($section)) !== null) {
            $section = $bigger;
            $drop = $this->drop($length, $current, $section, $threePhase);
        }
        if ($drop + $inputDrop > $kind->dropLimitPercent()) {
            $warnings[] = sprintf('Потеря напряжения %.1f %% больше допустимых %.0f %% — разделите группу или перенесите щит.', $drop + $inputDrop, $kind->dropLimitPercent());
        }

        $cores = $threePhase ? 5 : 3;
        $poles = $threePhase ? '3P' : '1P';
        $breaker = $kind->needsRcd() ? 'АВДТ C'.$breakerA.' '.($threePhase ? '3P+N' : '1P+N').' 30 мА' : 'АВ C'.$breakerA.' '.$poles;

        if ($title === '') {
            $title = $this->titleFor($kind, $items);
        }
        ksort($counts);

        return new GroupResult(
            number: $number,
            title: $title,
            kind: $kind,
            auto: $auto,
            devices: $counts,
            powerKw: round($power, 2),
            currentA: round($current, 1),
            threePhase: $threePhase,
            breaker: $breaker,
            breakerA: $breakerA,
            sectionMm2: $section,
            cable: 'ВВГнг(А)-LS '.$cores.'×'.$this->sectionLabel($section),
            lengthM: round($length, 1),
            hiddenLengthM: round($length, 1),
            dropPercent: round($drop, 2),
            totalDropPercent: round($drop + $inputDrop, 2),
            phase: $threePhase ? 'L1–L3' : null,
            warnings: $warnings,
            routes: $routes,
            manualRouteFloors: $manual,
        );
    }

    /** @param  list<array{0: DesignFloor, 1: DesignDevice}>  $items */
    private function titleFor(GroupKind $kind, array $items): string
    {
        $floorNames = [];
        foreach ($items as [$floor]) {
            $floorNames[$floor->name] = true;
        }

        return $kind->label().': '.implode(', ', array_keys($floorNames));
    }

    /**
     * Длина кабеля группы, м: по каждому этажу — от щита (или стояка) через все точки
     * по ближайшей, под прямыми углами, с запасом; плюс опуски, хвост в щите и стояки.
     *
     * Если трассу группы на этаже провели вручную — длина по ней (запас 5 %), иначе — сама.
     * Трасса возвращается линиями (ломаные с углами; нарисованных может быть несколько —
     * ветки): их рисуют редактор, страница проекта и листы.
     *
     * @param  list<array{0: DesignFloor, 1: DesignDevice}>  $items
     * @param  list<DesignFloor>  $floors
     * @return array{0: float, 1: list<string>, 2: array<int, list<list<array{0: int, 1: int}>>>, 3: list<int>}
     */
    private function length(int $number, array $items, DesignDevice $panel, DesignFloor $panelFloor, array $floors): array
    {
        $warnings = [];
        $byFloor = [];
        foreach ($items as [$floor, $device]) {
            $byFloor[$floor->id] ??= ['floor' => $floor, 'devices' => []];
            $byFloor[$floor->id]['devices'][] = $device;
        }

        $total = self::PANEL_TAIL_M;
        $routes = [];
        $manualFloors = [];
        foreach ($byFloor as $part) {
            $floor = $part['floor'];
            $mm = (float) $floor->mmPerPixel();
            if ($floor->id === $panelFloor->id) {
                $start = [$panel->x, $panel->y];
            } else {
                $riser = $this->riser($floor);
                $panelRiser = $this->riser($panelFloor);
                if ($riser === null || $panelRiser === null) {
                    $warnings[] = 'Нет стояка на этаже «'.($riser === null ? $floor->name : $panelFloor->name).'» — длина между этажами оценена грубо.';
                }
                $start = $riser ?? [intdiv($floor->image_width, 2), intdiv($floor->image_height, 2)];
                $total += abs($floor->position - $panelFloor->position) * self::FLOOR_HEIGHT_M;
                if ($panelRiser !== null) {
                    $total += $this->manhattan([$panel->x, $panel->y], $panelRiser) * (float) $panelFloor->mmPerPixel() / 1000 * self::ROUTE_MARGIN;
                }
            }

            foreach ($part['devices'] as $device) {
                $total += self::DROP_M[$device->kind->value] ?? 0.0;
            }

            $manual = $floor->routes->first(fn (DesignRoute $route): bool => $route->group_no === $number);
            $lines = $manual === null ? [] : $manual->polylines();
            if ($lines !== []) {
                // Нарисованные линии группы (могут ветвиться): длина — сумма всех линий.
                $routes[$floor->id] = $lines;
                $manualFloors[] = $floor->id;
                foreach ($lines as $line) {
                    $total += $this->polylineLength($line) * $mm / 1000 * self::MANUAL_ROUTE_MARGIN;
                }

                continue;
            }

            $route = 0.0;
            $point = $start;
            $points = [$start];
            foreach ($this->routeOrder($part['devices'], $start) as $device) {
                $next = [$device->x, $device->y];
                $route += $this->manhattan($point, $next);
                // Угол под прямым углом — явной точкой: ломаную рисуют без догадок, её можно править.
                if ($point[0] !== $next[0] && $point[1] !== $next[1]) {
                    $points[] = [$next[0], $point[1]];
                }
                $points[] = $next;
                $point = $next;
            }
            $routes[$floor->id] = [$points];
            $total += $route * $mm / 1000 * self::ROUTE_MARGIN;
        }

        return [$total, $warnings, $routes, $manualFloors];
    }

    /**
     * Длина ломаной в пикселях.
     *
     * @param  list<array{0: int, 1: int}>  $points
     */
    private function polylineLength(array $points): float
    {
        $length = 0.0;
        for ($i = 1, $n = count($points); $i < $n; $i++) {
            $length += hypot($points[$i][0] - $points[$i - 1][0], $points[$i][1] - $points[$i - 1][1]);
        }

        return $length;
    }

    /** @return array{0: int, 1: int}|null */
    private function riser(DesignFloor $floor): ?array
    {
        foreach ($floor->devices as $device) {
            if ($device->kind === DeviceKind::Riser) {
                return [$device->x, $device->y];
            }
        }

        return null;
    }

    /**
     * @param  array{0: int, 1: int}  $a
     * @param  array{0: int, 1: int}  $b
     */
    private function manhattan(array $a, array $b): int
    {
        return abs($a[0] - $b[0]) + abs($a[1] - $b[1]);
    }

    /**
     * Однофазные группы — на наименее загруженную фазу, начиная с самых мощных;
     * трёхфазные делят мощность поровну.
     *
     * @param  list<GroupResult>  $groups
     * @return array{groups: list<GroupResult>, loads: array<string, float>}
     */
    private function balancePhases(array $groups): array
    {
        $loads = ['L1' => 0.0, 'L2' => 0.0, 'L3' => 0.0];
        $phaseOf = [];
        foreach ($groups as $group) {
            if ($group->threePhase) {
                foreach (array_keys($loads) as $phase) {
                    $loads[$phase] += $group->powerKw / 3;
                }
            }
        }
        $single = array_values(array_filter($groups, fn (GroupResult $g): bool => ! $g->threePhase));
        usort($single, fn (GroupResult $a, GroupResult $b): int => [$b->powerKw, $a->number] <=> [$a->powerKw, $b->number]);
        foreach ($single as $group) {
            $phase = 'L1';
            foreach ($loads as $candidate => $kw) {
                if ($kw < $loads[$phase]) {
                    $phase = $candidate;
                }
            }
            $loads[$phase] += $group->powerKw;
            $phaseOf[$group->number] = $phase;
        }

        $result = [];
        foreach ($groups as $group) {
            $result[] = $group->threePhase ? $group : $group->withPhase($phaseOf[$group->number]);
        }

        return ['groups' => $result, 'loads' => array_map(fn (float $kw): float => round($kw, 2), $loads)];
    }

    private function current(float $kw, float $cos, bool $threePhase): float
    {
        return $threePhase
            ? $kw * 1000 / (sqrt(3) * self::LINE_VOLTAGE * $cos)
            : $kw * 1000 / (self::VOLTAGE * $cos);
    }

    private function breakerFor(float $current, int $min): int
    {
        foreach (self::BREAKERS as $rating) {
            if ($rating >= $min && $rating >= $current) {
                return $rating;
            }
        }

        return self::BREAKERS[count(self::BREAKERS) - 1];
    }

    /** Наименьшее сечение не меньше заданного, чей допустимый ток не ниже номинала автомата (ПУЭ 3.1.11). */
    private function sectionFor(int $breakerA, float $min): float
    {
        foreach (self::ALLOWED_CURRENT as $section => $allowed) {
            if ((float) $section >= $min && $allowed >= $breakerA) {
                return (float) $section;
            }
        }

        return 25.0;
    }

    private function nextSection(float $section): ?float
    {
        foreach (array_keys(self::ALLOWED_CURRENT) as $candidate) {
            if ((float) $candidate > $section) {
                return (float) $candidate;
            }
        }

        return null;
    }

    /** Потеря напряжения линии, %: однофазная — два провода, трёхфазная — √3. */
    private function drop(float $lengthM, float $current, float $section, bool $threePhase): float
    {
        return $threePhase
            ? sqrt(3) * $lengthM * $current * self::RHO / ($section * self::LINE_VOLTAGE) * 100
            : 2 * $lengthM * $current * self::RHO / ($section * self::VOLTAGE) * 100;
    }

    private function sectionLabel(float $section): string
    {
        return str_replace('.', ',', (string) $section);
    }

    /**
     * Ведомость объёмов работ. Названия — как в ВОР прототипа дома, чтобы калькулятор
     * сам нашёл их в прайсе по ключевым словам.
     *
     * @param  list<GroupResult>  $groups
     * @return list<WorkLine>
     */
    private function works(DesignProject $project, array $groups, int $panelSize, string $inputCable): array
    {
        $count = fn (DeviceKind ...$kinds): int => $this->countDevices($project, ...$kinds);
        $repair = $project->mounting === MountingMethod::Repair;

        $cable = [];
        $hidden = 0.0;
        foreach ($groups as $group) {
            $cable[$group->cable] = ($cable[$group->cable] ?? 0.0) + $group->lengthM;
            $hidden += $group->hiddenLengthM;
        }
        ksort($cable);

        // Установка автоматов и дифавтоматов входит в сборку щита (решение владельца 05.12.2026).
        $lines = [
            new WorkLine('Сборка и установка щита ЩР-1 на '.$this->modules($panelSize), 'компл', 1000, 'с автоматами, дифавтоматами и ГЗШ'),
        ];
        if ($repair) {
            $lines[] = new WorkLine('Штробление стен под кабель', 'м', (int) ceil($hidden) * 1000, 'по длине кабеля в штрабе');
        }
        foreach ($cable as $name => $metres) {
            $lines[] = new WorkLine('Прокладка кабеля '.$name.' '.($repair ? 'в штрабе' : 'на скобах по стене под штукатурку'), 'м', (int) ceil($metres) * 1000);
        }
        $lines[] = new WorkLine('Прокладка кабеля '.$inputCable.' открыто (ввод от ЩУ)', 'м', (int) ceil(self::INPUT_LENGTH_M * 1.2) * 1000);

        $sockets = $count(DeviceKind::Socket, DeviceKind::SocketIp44);
        $switches = $count(DeviceKind::Switch);
        $switches2 = $count(DeviceKind::Switch2);
        $lan = $project->low_current ? $count(DeviceKind::Lan) : 0;
        $candidates = [
            ['Установка подрозетника', 'шт', $sockets + $switches + $switches2 + $lan, ''],
            ['Установка розетки с заземлением', 'шт', $sockets, ''],
            ['Установка выключателя одноклавишного', 'шт', $switches, ''],
            ['Установка выключателя двухклавишного', 'шт', $switches2, ''],
            ['Установка распаечной коробки с расключением', 'шт', $count(DeviceKind::JunctionBox), ''],
            ['Установка потолочного светильника', 'шт', $count(DeviceKind::Lamp), ''],
            ['Установка настенного светильника наружного IP65', 'шт', $count(DeviceKind::LampOutdoor), ''],
            ['Подключение котла, бойлера или насоса через клеммную коробку', 'шт', $count(DeviceKind::PowerOutlet), ''],
            ['Подключение электроплиты', 'шт', $count(DeviceKind::Stove), ''],
        ];
        if ($project->low_current) {
            $candidates[] = ['Монтаж и подключение розетки RJ-45 с кроссировкой', 'точка', $lan, ''];
            $candidates[] = ['Монтаж IP-камеры', 'шт', $count(DeviceKind::Camera), ''];
            $candidates[] = ['Монтаж вызывной панели домофона', 'шт', $count(DeviceKind::Intercom), ''];
        }
        foreach ($candidates as [$name, $unit, $quantity, $note]) {
            if ($quantity > 0) {
                $lines[] = new WorkLine($name, $unit, $quantity * 1000, $note);
            }
        }

        return array_values(array_filter($lines, fn (WorkLine $line): bool => $line->quantityMilli > 0));
    }

    /**
     * Ведомость материалов. Коды — ключи справочника материалов, где лежат ссылки на магазины.
     * Светильники не входят: их выбирает заказчик.
     *
     * @param  list<GroupResult>  $groups
     * @return list<MaterialLine>
     */
    private function materials(DesignProject $project, array $groups, int $panelSize, int $inputA, int $inputCores, float $inputSection): array
    {
        $count = fn (DeviceKind ...$kinds): int => $this->countDevices($project, ...$kinds);
        $threePhaseSupply = $project->phases === SupplyPhases::Three;

        /** @var array<string, array{name: string, unit: string, milli: int}> $lines */
        $lines = [];
        $add = function (string $code, string $name, string $unit, int $milli) use (&$lines): void {
            if ($milli <= 0) {
                return;
            }
            $lines[$code] ??= ['name' => $name, 'unit' => $unit, 'milli' => 0];
            $lines[$code]['milli'] += $milli;
        };

        $add('panel-'.$panelSize, 'Щит распределительный модульный на '.$this->modules($panelSize).', с шинами N и PE', 'шт', 1000);
        $poles = $threePhaseSupply ? '3P' : '2P';
        $add('breaker-'.strtolower($poles).'-c'.$inputA, 'Выключатель автоматический '.$poles.' C'.$inputA.' (вводной)', 'шт', 1000);

        $cableMetres = [];
        $groupMetres = 0.0;
        foreach ($groups as $group) {
            if (! $group->kind->needsRcd()) {
                $add('breaker-1p-c'.$group->breakerA, 'Выключатель автоматический 1P C'.$group->breakerA, 'шт', 1000);
            } elseif ($group->threePhase) {
                $add('rcbo-3p-c'.$group->breakerA, 'Дифавтомат 3P+N C'.$group->breakerA.' 30 мА', 'шт', 1000);
            } else {
                $add('rcbo-1p-c'.$group->breakerA, 'Дифавтомат 1P+N C'.$group->breakerA.' 30 мА тип A', 'шт', 1000);
            }
            $key = ($group->threePhase ? 5 : 3).'|'.$this->sectionLabel($group->sectionMm2);
            $cableMetres[$key] = ($cableMetres[$key] ?? 0.0) + $group->lengthM;
            $groupMetres += $group->lengthM;
        }
        $inputKey = $inputCores.'|'.$this->sectionLabel($inputSection);
        $cableMetres[$inputKey] = ($cableMetres[$inputKey] ?? 0.0) + self::INPUT_LENGTH_M * 1.2;
        ksort($cableMetres);
        foreach ($cableMetres as $key => $metres) {
            [$cores, $section] = explode('|', $key);
            $add('cable-'.$cores.'x'.str_replace(',', '.', $section), 'Кабель ВВГнг(А)-LS '.$cores.'×'.$section, 'м', (int) ceil($metres) * 1000);
        }

        $sockets = $count(DeviceKind::Socket);
        $socketsIp44 = $count(DeviceKind::SocketIp44);
        $switches = $count(DeviceKind::Switch);
        $switches2 = $count(DeviceKind::Switch2);
        $lan = $project->low_current ? $count(DeviceKind::Lan) : 0;
        $add('socket', 'Розетка с заземлением скрытой установки', 'шт', $sockets * 1000);
        $add('socket-ip44', 'Розетка с заземлением и крышкой IP44', 'шт', $socketsIp44 * 1000);
        $add('switch-1', 'Выключатель одноклавишный скрытой установки', 'шт', $switches * 1000);
        $add('switch-2', 'Выключатель двухклавишный скрытой установки', 'шт', $switches2 * 1000);
        $add('box-junction', 'Коробка распаечная с клеммами', 'шт', $count(DeviceKind::JunctionBox) * 1000);
        $add('box-socket', 'Подрозетник 68 мм', 'шт', ($sockets + $socketsIp44 + $switches + $switches2 + $lan) * 1000);
        $add('box-terminal', 'Коробка с клеммами для подключения котла, бойлера, насоса', 'шт', $count(DeviceKind::PowerOutlet) * 1000);
        if ($project->mounting !== MountingMethod::Repair) {
            $add('cable-clip', 'Дюбель-хомут для круглого кабеля 5–10 мм', 'шт', (int) ceil($groupMetres / self::CLIP_STEP_M) * 1000);
        }

        $result = [];
        foreach ($lines as $code => $line) {
            $result[] = new MaterialLine($code, $line['name'], $line['unit'], $line['milli']);
        }

        return $result;
    }

    /** «24 модуля», «36 модулей», «21 модуль». */
    private function modules(int $n): string
    {
        $word = match (true) {
            $n % 100 >= 11 && $n % 100 <= 14 => 'модулей',
            $n % 10 === 1 => 'модуль',
            $n % 10 >= 2 && $n % 10 <= 4 => 'модуля',
            default => 'модулей',
        };

        return $n.' '.$word;
    }

    private function countDevices(DesignProject $project, DeviceKind ...$kinds): int
    {
        $n = 0;
        foreach ($project->floors as $floor) {
            foreach ($floor->devices as $device) {
                $n += in_array($device->kind, $kinds, true) ? 1 : 0;
            }
        }

        return $n;
    }

    /** @return list<string> */
    private function assumptions(): array
    {
        return [
            'Мощности: светильник 60 Вт; розетка 0,4 кВт, но не больше 2 кВт на группу; одна розетка в группе — выделенная линия под прибор, 2,2 кВт; силовой вывод (котёл, бойлер, насос) — 2 кВт; электроплита — 7 кВт. cos φ 0,95, плита — 1.',
            'Длины: трасса по стенам под прямыми углами от щита через все точки группы, запас ×1,15; опуски: розетка и силовой вывод 2 м, выключатель 1,5 м, светильник 0,5 м, наружный 1 м; в щите 1,5 м на группу; между этажами 3 м; ввод от щита учёта 10 м.',
            'Кабель ВВГнг(А)-LS, допустимые токи — ПУЭ табл. 1.3.6, медь 0,0225 Ом·мм²/м. Если потеря напряжения не проходит, сечение увеличивается автоматически.',
            'Материалы: без светильников (их выбирает заказчик); крепление кабеля под штукатурку — дюбель-хомут через 0,4 м; при ремонте кабель в штрабе крепится гипсом, хомуты не нужны.',
            'Группы без номера собираются сами: свет этажа, розетки этажа, наружный свет; каждый силовой вывод, электроплита и розетка IP44 — отдельной линией.',
        ];
    }
}
