@extends('layouts.app')

@section('title', $floor->name.' — '.$floor->project->name)
@section('main_class', 'wide editor-page')

@section('top')
    <div class="top-row">
        <div>
            <h1>{{ $floor->name }}</h1>
            <p class="sub">{{ $floor->project->name }}@if ($floor->hasDrawingScale()) · чертёж 1:{{ $floor->drawing_scale }}@elseif ($floor->hasScale()) · дом {{ number_format((int) $floor->length_mm, 0, ',', ' ') }} × {{ number_format((int) $floor->width_mm, 0, ',', ' ') }} мм @endif</p>
        </div>
        <a class="button secondary small" href="{{ route('design.show', $floor->project) }}#raschet">К проекту и расчёту</a>
    </div>
@endsection

{{-- Без нижнего меню: всё место — плану. --}}
@section('bottom')
    <span hidden></span>
@endsection

@section('content')
    <style>
        main.editor-page { max-width:none; padding:8px 12px 12px; }
        .editor { display:grid; grid-template-columns:190px minmax(0,1fr); gap:8px; height:calc(100dvh - 120px); min-height:420px; }
        .palette { display:flex; flex-direction:column; gap:4px; overflow-y:auto; }
        /* Палитра: значок в одной колонке, название слева, выбранный инструмент — тёмный (владелец 06.12). */
        .palette button { display:flex; align-items:center; justify-content:flex-start; gap:8px; width:100%; min-height:34px; font-size:13px; line-height:1.2; padding:4px 8px; text-align:left; }
        .palette button .name { flex:1; min-width:0; text-align:left; }
        /* «Комната» и тип новой комнаты — друг под другом, список во всю ширину. */
        .palette .room-row { display:flex; flex-direction:column; gap:4px; }
        .palette .room-row select { width:100%; }
        .palette button:not([aria-pressed="true"]) { background:#fff; color:var(--ink, #111); }
        .palette button[aria-pressed="true"] { background:var(--ink, #111); border-color:var(--ink, #111); color:#fff; box-shadow:0 0 0 2px rgba(0,0,0,0.15); }
        .palette button[aria-pressed="true"] .mark { background:#ffd54f; color:#111; }
        .palette .mark { display:inline-flex; flex:none; width:34px; justify-content:center; border-radius:6px; background:#ffd54f; color:#111; font-size:11px; font-weight:700; padding:2px 0; }
        .palette label { font-size:12px; }
        .work { display:flex; flex-direction:column; gap:6px; min-height:0; }
        .editor-bar { display:flex; flex:none; gap:6px; align-items:center; flex-wrap:wrap; }
        .editor-bar .hint { flex:1; min-width:200px; font-size:13px; margin:0; }
        .canvas { flex:1; min-height:0; border:1px solid var(--line); border-radius:12px; background:#fff; overflow:hidden; touch-action:none; position:relative; }
        .canvas svg { display:block; width:100%; height:100%; cursor:crosshair; user-select:none; }
        .canvas svg.panning { cursor:grabbing; }
        /* Режим «карандаш» — курсор-карандаш, остриё внизу слева (просьба владельца 06.12). */
        .canvas svg.pencil, .canvas svg.pencil * { cursor:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='24' height='24' viewBox='0 0 24 24'%3E%3Cpath d='M3 21l1.5-5.5L16 4l4 4L8.5 19.5z' fill='%23f5c542' stroke='%23000' stroke-width='1.3' stroke-linejoin='round'/%3E%3Cpath d='M16 4l2-2 4 4-2 2z' fill='%23e57373' stroke='%23000' stroke-width='1.3' stroke-linejoin='round'/%3E%3Cpath d='M3 21l1.5-5.5 4 4z' fill='%23555'/%3E%3C/svg%3E") 3 21, crosshair !important; }
        /* Ластик стирает нарисованную трассу; горячая точка — нижний край. */
        .canvas svg.eraser, .canvas svg.eraser * { cursor:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='24' height='24' viewBox='0 0 24 24'%3E%3Cpath d='M3 17l9-9 7 7-5 5H7z' fill='%23f48fb1' stroke='%23000' stroke-width='1.3' stroke-linejoin='round'/%3E%3Cpath d='M12 8l4-4 7 7-4 4z' fill='%2390caf9' stroke='%23000' stroke-width='1.3' stroke-linejoin='round'/%3E%3C/svg%3E") 5 19, crosshair !important; }
        .frame-form { display:flex; flex:none; gap:8px; align-items:end; flex-wrap:wrap; background:var(--hotbg, #fff4e5); border-radius:10px; padding:8px 10px; }
        .frame-form[hidden] { display:none; }
        .frame-form label { font-size:13px; }
        .frame-form input { width:130px; }
        @media (max-width:800px) {
            .editor { grid-template-columns:1fr; grid-template-rows:48px minmax(0,1fr); height:calc(100dvh - 110px); }
            .palette { flex-direction:row; align-items:center; overflow-x:auto; overflow-y:hidden; height:48px; }
            .palette button { flex:none; width:auto; height:36px; min-height:36px; }
            .palette button .name { flex:none; white-space:nowrap; }
            .palette .room-row { flex:none; flex-direction:row; align-items:center; }
            .palette .room-row select { width:auto; }
            .palette label { flex:none; display:flex; align-items:center; gap:4px; white-space:nowrap; }
            .palette label input { width:70px; }
            .editor-bar .hint { flex-basis:100%; }
        }
    </style>

    @if ($errors->any())
        <div class="flash err" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="editor">
        <div class="palette" role="toolbar" aria-label="Что ставить">
            <button type="button" class="secondary" id="pencil-tool" @disabled(! $floor->hasScale())><span class="mark">✏</span><span class="name">Трасса карандашом</span></button>
            <button type="button" class="secondary" id="eraser-tool" @disabled(! $floor->hasScale())><span class="mark">⌫</span><span class="name">Ластик</span></button>
            <button type="button" class="secondary" id="frame-tool" data-frame="1"><span class="mark">▭</span><span class="name">{{ $floor->hasDrawingScale() ? 'Выбрать нужное' : ($floor->hasScale() ? 'Рамка и размеры' : 'Обвести дом') }}</span></button>
            @foreach ($kinds as $kind)
                <button type="button" class="secondary" data-tool="{{ $kind->value }}" @disabled(! $floor->hasScale())><span class="mark">{{ $kind->mark() }}</span><span class="name">{{ $kind->label() }}</span></button>
            @endforeach
            <div class="room-row">
                <button type="button" class="secondary" id="room-tool" @disabled(! $floor->hasScale())><span class="mark">⬚</span><span class="name">Комната</span></button>
                <select id="room-kind" aria-label="Тип новой комнаты" title="Тип новой комнаты">
                    @foreach ($roomKinds as $roomKind)
                        <option value="{{ $roomKind->value }}">{{ $roomKind->label() }}</option>
                    @endforeach
                </select>
            </div>
            <label>Группа для новых и выбранного
                <input type="number" id="group" min="1" max="99" placeholder="авто" inputmode="numeric">
            </label>
            <button type="button" class="secondary" id="delete" disabled>Удалить выбранное</button>
            @if ($floor->hasDrawingScale())
                <details style="font-size:12px">
                    <summary class="muted">Чертёж не 1:100?</summary>
                    <form method="post" action="{{ route('design.floors.scale', $floor) }}" style="display:flex;gap:4px;align-items:center;margin-top:4px">
                        @csrf
                        @method('put')
                        <select name="drawing_scale" aria-label="Масштаб чертежа">
                            @foreach ([25, 50, 75, 100, 200] as $scale)
                                <option value="{{ $scale }}" @selected($floor->drawing_scale === $scale)>1:{{ $scale }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="secondary small">ОК</button>
                    </form>
                    <span class="muted">Масштаб написан в штампе или под названием плана. У планов домов почти всегда 1:100.</span>
                </details>
            @endif
        </div>

        <div class="work">
            <div class="editor-bar">
                <p class="hint" id="hint" role="status"></p>
                <span id="room-edit" hidden style="display:none;gap:6px;align-items:center">
                    <span>Комната:</span>
                    <select id="room-edit-kind" aria-label="Тип выбранной комнаты">
                        @foreach ($roomKinds as $roomKind)
                            <option value="{{ $roomKind->value }}">{{ $roomKind->label() }}</option>
                        @endforeach
                    </select>
                    <button type="button" class="secondary small" id="room-delete">Удалить комнату</button>
                </span>
                <button type="button" class="secondary small" id="zoom-fit">Весь план</button>
                <button type="button" class="small" id="save" @disabled(! $floor->hasScale())>Сохранить</button>
            </div>

            <form class="frame-form" id="frame-form" method="post" action="{{ route('design.floors.frame', $floor) }}" hidden>
                @csrf
                @method('put')
                <input type="hidden" name="x" id="frame-x">
                <input type="hidden" name="y" id="frame-y">
                <input type="hidden" name="w" id="frame-w">
                <input type="hidden" name="h" id="frame-h">
                @if ($floor->hasDrawingScale())
                    <span id="frame-size" style="font-size:13px"></span>
                @else
                    <label>Длина дома (слева направо), мм
                        <input type="number" name="length_mm" min="1000" max="100000" step="1" inputmode="numeric" placeholder="например, 10250" value="{{ $floor->length_mm }}" required>
                    </label>
                    <label>Ширина дома (сверху вниз), мм
                        <input type="number" name="width_mm" min="1000" max="100000" step="1" inputmode="numeric" placeholder="например, 7740" value="{{ $floor->width_mm }}" required>
                    </label>
                @endif
                <button type="submit">Готово</button>
                <button type="button" class="secondary" id="frame-cancel">Отмена</button>
                <span class="muted" style="font-size:12px;flex-basis:100%">{{ $floor->hasDrawingScale() ? 'План обрежется по рамке с небольшим полем — соседние чертежи и штамп уйдут.' : 'Размеры — по наружным стенам, обычно они подписаны на плане (крайние размерные цепочки). План обрежется по рамке с небольшим полем.' }}</span>
            </form>

            <div class="canvas" id="canvas">
                <svg id="plan" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {{ $floor->image_width }} {{ $floor->image_height }}" preserveAspectRatio="xMidYMid meet">
                    <image href="{{ route('design.floors.image', $floor) }}?v={{ $floor->updated_at?->timestamp }}" x="0" y="0" width="{{ $floor->image_width }}" height="{{ $floor->image_height }}"/>
                    <g id="frame-layer"></g>
                    <g id="room-layer"></g>
                    <g id="route-layer"></g>
                    <g id="device-layer"></g>
                    <g id="room-top"></g>
                </svg>
            </div>
        </div>
    </div>
@endsection

@php
    $savedFrame = $floor->frame_w !== null && $floor->length_mm !== null
        ? ['x' => $floor->frame_x, 'y' => $floor->frame_y, 'w' => $floor->frame_w, 'h' => $floor->frame_h, 'l' => $floor->length_mm, 'b' => $floor->width_mm]
        : null;
@endphp

@push('scripts')
<script>
(() => {
    const kinds = @json(collect($kinds)->mapWithKeys(fn ($k) => [$k->value => ['mark' => $k->mark(), 'label' => $k->label()]]));
    const W = {{ $floor->image_width }}, H = {{ $floor->image_height }};
    const savedFrame = {{ \Illuminate\Support\Js::from($savedFrame) }};
    // Миллиметров в пикселе по масштабу чертежа PDF; null — у плана нет масштаба, размеры вписываются.
    const autoMmPerPx = {{ \Illuminate\Support\Js::from($floor->hasDrawingScale() ? $floor->mmPerPixel() : null) }};
    const hasScale = {{ $floor->hasScale() ? 'true' : 'false' }};
    const state = {
        devices: @json($devices),
        // Комнаты — по ним собираются розеточные группы: кухня на 3, санузел отдельно, гостиная с прихожей вместе.
        rooms: @json($rooms),
        drawingRoom: null, selectedRoom: null,
        // Нарисованные линии: {group, key, points}. Линия от щита — новая группа, от устройства —
        // его группа; устройства на линии входят в группу (решение владельца 06.12).
        lines: [],
        tool: null, selected: null, dirty: false,
        framing: !hasScale, frame: null,
        view: { x: 0, y: 0, w: W, h: H },
    };
    const svg = document.getElementById('plan');
    const layer = document.getElementById('device-layer');
    const frameLayer = document.getElementById('frame-layer');
    const roomLayer = document.getElementById('room-layer');
    // Название комнаты и уголки — поверх значков, чтобы их можно было взять мышкой.
    const roomTop = document.getElementById('room-top');
    const roomLabels = @json(collect($roomKinds)->mapWithKeys(fn ($k) => [$k->value => $k->label()]));
    const hint = document.getElementById('hint');
    const frameForm = document.getElementById('frame-form');
    const NS = 'http://www.w3.org/2000/svg';
    const colors = @json($groupColors);
    // Трассы групп по последней сохранённой расстановке (считает сервер). Нарисованные (manual)
    // переходят в state.lines и правятся здесь же; трассы программы после правок скрыты до сохранения.
    const routes = @json($routes);
    const LIGHT = ['lamp', 'lamp_outdoor', 'switch', 'switch_2'];
    const SOCKET = ['socket', 'socket_ip44'];
    routes.filter((r) => r.manual).forEach((r) => r.lines.forEach((points) => state.lines.push({ group: r.group, key: null, points })));
    // Группа устройства: заданная (нарисованной линией или вручную) или та, что дала программа.
    const autoGroup = (d) => { const r = routes.find((x) => !x.manual && x.lines.some((l) => l.some((p) => p[0] === d.x && p[1] === d.y))); return r ? r.group : null; };
    const groupOf = (d) => d.group || autoGroup(d);
    state.devices.forEach((d) => { if (d.group && state.lines.some((l) => l.group === d.group)) d.byLine = true; });
    // Клавиша линии (двухклавишный выключатель) — по светильникам на ней: продолжение линии её сохраняет.
    state.lines.forEach((l) => {
        const lamp = state.devices.find((d) => d.key && l.points.some((p) => p[0] === d.x && p[1] === d.y));
        if (lamp) l.key = lamp.key;
    });
    const routeLayer = document.getElementById('route-layer');
    const fmt = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');

    // Сколько единиц плана в одном пикселе экрана — значки рисуются постоянного экранного размера.
    const unit = () => {
        const r = svg.getBoundingClientRect();
        return Math.max(state.view.w / (r.width || 1), state.view.h / (r.height || 1));
    };
    const point = (e) => {
        const p = svg.createSVGPoint(); p.x = e.clientX; p.y = e.clientY;
        const m = p.matrixTransform(svg.getScreenCTM().inverse());
        return { x: Math.min(W, Math.max(0, Math.round(m.x))), y: Math.min(H, Math.max(0, Math.round(m.y))) };
    };
    const el = (name, attrs) => {
        const n = document.createElementNS(NS, name);
        Object.entries(attrs).forEach(([k, v]) => n.setAttribute(k, v));
        return n;
    };

    const setHint = (text) => {
        if (text) { hint.textContent = text; return; }
        const t = state.tool;
        if (t === 'eraser') {
            hint.textContent = 'Ластик: проведите по нарисованной линии — она сотрётся, устройства на ней вернутся в группы программы. Выключить — Esc или «Ластик».';
            return;
        }
        if (t === 'pencil') {
            hint.textContent = 'Карандаш: линия от щита (ЩР или стояка) — новая группа; от розетки или светильника — та же группа. Значки на линии и на её конце входят в группу. Сохранить — в конце, кнопкой «Сохранить».';
            return;
        }
        hint.textContent = state.framing
            ? (autoMmPerPx
                ? (state.frame ? 'Рамка есть — нажмите «Готово», лишнее обрежется. Нарисовать заново — протяните мышкой ещё раз.'
                    : 'Обведите рамкой нужный план (без соседних чертежей и штампа): зажмите мышку в углу и протяните до противоположного. Двигать план — стрелками на клавиатуре или правой кнопкой мыши.')
                : state.frame ? 'Рамка есть. Впишите длину и ширину дома ниже и нажмите «Готово». Нарисовать заново — просто протяните мышкой ещё раз.'
                : 'Шаг 1. Обведите рамкой ТОЛЬКО дом — по наружным стенам нужного плана (не весь лист): зажмите мышку в углу стены и протяните до противоположного угла. Двигать план — стрелками на клавиатуре или правой кнопкой мыши.')
            : t === 'room' ? 'Новая комната: выберите тип в списке под кнопкой и протяните рамку по стенам. Готовую комнату — щёлкните по её названию: сверху появится её тип.'
            : t ? 'Щёлкайте по плану, где стоит «' + kinds[t].label + '». Колесо — приблизить; двигать план — перетащить мышкой, стрелками на клавиатуре или двумя пальцами на тачпаде.'
            : 'Выберите слева, что ставить. Значок можно перетащить; выбранный удаляется клавишей Delete. Устройств: ' + state.devices.length + (state.dirty ? ' · есть несохранённое' : '');
    };

    const render = () => {
        const u = unit();
        const R = 9 * u;
        frameLayer.replaceChildren();
        const f = state.framing ? state.frame : savedFrame;
        if (f) {
            frameLayer.append(el('rect', { x: f.x, y: f.y, width: f.w, height: f.h, fill: state.framing ? 'rgba(21,101,192,0.08)' : 'none', stroke: '#1565c0', 'stroke-width': 2 * u, 'stroke-dasharray': (8 * u) + ' ' + (5 * u) }));
            if (!state.framing && f.l) {
                const t = el('text', { x: f.x + f.w / 2, y: f.y - 6 * u, 'text-anchor': 'middle', 'font-size': 13 * u, 'font-family': 'sans-serif', fill: '#1565c0' });
                t.textContent = fmt(f.l) + ' × ' + fmt(f.b) + ' мм';
                frameLayer.append(t);
            }
        }
        svg.classList.toggle('pencil', state.tool === 'pencil');
        svg.classList.toggle('eraser', state.tool === 'eraser');
        routeLayer.replaceChildren();
        const polyline = (pts) => pts.map((p) => p[0] + ',' + p[1]).join(' ');
        const label = (pt, text, color) => {
            const t = el('text', { x: pt[0] + 12 * u, y: pt[1] - 12 * u, 'font-size': 11 * u, 'font-family': 'sans-serif', 'font-weight': 700, fill: color });
            t.textContent = text;
            routeLayer.append(t);
        };
        // Трассы программы видны всегда (владелец 06.12: «пропали трассы»); после правок — бледнее:
        // программа пересчитает их при сохранении.
        if (!state.framing) {
            routes.filter((r) => !r.manual && !state.lines.some((l) => l.group === r.group)).forEach((r) => {
                r.lines.forEach((pts) => routeLayer.append(el('polyline', { points: polyline(pts), fill: 'none', stroke: r.color, 'stroke-width': 2 * u, 'stroke-opacity': state.dirty ? 0.3 : 0.55, 'stroke-dasharray': (6 * u) + ' ' + (3 * u), 'stroke-linejoin': 'round' })));
                label(r.lines[0][1] || r.lines[0][0], 'гр.' + r.group, r.color);
            });
        }
        const labelled = new Set();
        state.lines.forEach((l) => {
            const color = groupColor(l.group);
            routeLayer.append(el('polyline', { points: polyline(l.points), fill: 'none', stroke: color, 'stroke-width': 3 * u, 'stroke-opacity': 0.9, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }));
            if (!labelled.has(l.group)) { labelled.add(l.group); label(l.points[1] || l.points[0], 'гр.' + l.group + ' ✎', color); }
        });
        if (state.failedStroke && state.failedStroke.length > 1) {
            routeLayer.append(el('polyline', { points: polyline(state.failedStroke), fill: 'none', stroke: '#f57c00', 'stroke-width': 2 * u, 'stroke-dasharray': (6 * u) + ' ' + (4 * u), 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }));
        }
        if (state.stroke && state.stroke.length > 1) {
            routeLayer.append(el('polyline', { points: polyline(state.stroke), fill: 'none', stroke: state.tool === 'eraser' ? '#9e9e9e' : '#f57c00', 'stroke-width': 3 * u, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'stroke-opacity': 0.8 }));
        }
        roomLayer.replaceChildren();
        roomTop.replaceChildren();
        [...state.rooms, ...(state.drawingRoom ? [state.drawingRoom] : [])].forEach((r, i) => {
            const selected = i === state.selectedRoom;
            roomLayer.append(el('rect', { x: r.x, y: r.y, width: r.w, height: r.h, fill: selected ? 'rgba(46,125,50,0.12)' : 'rgba(46,125,50,0.04)', stroke: '#2e7d32', 'stroke-width': (selected ? 2.5 : 1.5) * u, 'stroke-dasharray': (6 * u) + ' ' + (4 * u), 'pointer-events': 'none' }));
            // Рамку и название можно взять мышкой: выбрать комнату, перетащить её (владелец 06.12).
            // Комнату можно взять и без инструмента, и с инструментом «Комната» (владелец 06.12).
            const hit = i < state.rooms.length && (!state.tool || state.tool === 'room');
            if (hit) roomLayer.append(el('rect', { x: r.x, y: r.y, width: r.w, height: r.h, fill: 'none', stroke: 'transparent', 'stroke-width': 14 * u, 'pointer-events': 'stroke', 'data-room': i, style: 'cursor:move' }));
            const label = el('text', { x: r.x + 5 * u, y: r.y + 14 * u, 'font-size': 12 * u, 'font-family': 'sans-serif', fill: '#2e7d32', 'font-weight': 600, 'pointer-events': hit ? 'auto' : 'none', style: hit ? 'cursor:pointer' : '' });
            if (hit) label.setAttribute('data-room', i);
            label.textContent = roomLabels[r.kind] || r.kind;
            if (hit) {
                // Белая подложка под названием: видно и легко попасть, даже если рядом значки.
                const bg = el('rect', { x: r.x + 2 * u, y: r.y + 2 * u, width: (label.textContent.length * 7 + 8) * u, height: 16 * u, rx: 3 * u, fill: '#fff', 'fill-opacity': 0.85, stroke: '#2e7d32', 'stroke-width': u, 'data-room': i, style: 'cursor:pointer' });
                roomTop.append(bg);
                roomTop.append(label);
            } else {
                roomLayer.append(label);
            }
            if (selected && i < state.rooms.length) {
                // Уголки: тянуть — менять размер.
                const k = 9 * u;
                [['nw', r.x, r.y], ['ne', r.x + r.w, r.y], ['sw', r.x, r.y + r.h], ['se', r.x + r.w, r.y + r.h]].forEach(([c, x, y]) => {
                    roomTop.append(el('rect', { x: x - k / 2, y: y - k / 2, width: k, height: k, fill: '#fff', stroke: '#2e7d32', 'stroke-width': 2 * u, 'data-room-handle': c, style: 'cursor:' + (c === 'nw' || c === 'se' ? 'nwse-resize' : 'nesw-resize') }));
                });
            }
        });
        layer.replaceChildren();
        state.devices.forEach((d, i) => {
            const g = el('g', { 'data-index': i });
            g.append(el('circle', { cx: d.x, cy: d.y, r: R, fill: d.group ? colors[(d.group - 1) % colors.length] : '#455a64', 'fill-opacity': 0.9, stroke: i === state.selected ? '#000' : '#fff', 'stroke-width': (i === state.selected ? 3 : 1.5) * u }));
            const t = el('text', { x: d.x, y: d.y + 3.2 * u, 'text-anchor': 'middle', 'font-size': 8.5 * u, 'font-family': 'sans-serif', 'font-weight': 600, fill: '#fff', 'pointer-events': 'none' });
            t.textContent = (kinds[d.kind]?.mark || '?') + (d.group ? d.group : '') + (d.key ? (d.key === 1 ? 'а' : 'б') : '');
            const title = el('title', {});
            title.textContent = (kinds[d.kind]?.label || d.kind) + (d.group ? ', группа ' + d.group : '') + (d.key ? ', клавиша ' + (d.key === 1 ? 'а' : 'б') : '');
            g.append(t, title);
            layer.append(g);
        });
        document.getElementById('delete').disabled = state.selected === null && state.selectedRoom === null;
        setHint();
        const roomEdit = document.getElementById('room-edit');
        const editing = state.selectedRoom !== null && (!state.tool || state.tool === 'room');
        roomEdit.hidden = !editing;
        roomEdit.style.display = editing ? 'inline-flex' : 'none';
        if (editing) {
            document.getElementById('room-edit-kind').value = state.rooms[state.selectedRoom].kind;
            hint.textContent = 'Комната выбрана: тип — в списке справа; размер — тяните белые уголки; переместить — тяните за рамку. Снять выбор — Esc.';
        }
    };
    const applyView = () => {
        const v = state.view;
        svg.setAttribute('viewBox', v.x + ' ' + v.y + ' ' + v.w + ' ' + v.h);
        render();
    };
    const zoomAt = (factor, cx, cy) => {
        const v = state.view;
        const w = Math.min(W * 1.5, Math.max(W / 40, v.w / factor));
        const h = w * v.h / v.w;
        state.view = { x: cx - (cx - v.x) * w / v.w, y: cy - (cy - v.y) * h / v.h, w, h };
        applyView();
    };
    const fit = () => { state.view = { x: 0, y: 0, w: W, h: H }; applyView(); };
    const center = () => ({ x: state.view.x + state.view.w / 2, y: state.view.y + state.view.h / 2 });

    // Колесо мыши — приблизить к курсору. Тачпад: два пальца двигают план, щипок — приближает
    // (браузер шлёт его как колесо с Ctrl). Shift + колесо — влево-вправо.
    const panBy = (dxScreen, dyScreen) => {
        const u = unit();
        state.view = { ...state.view, x: state.view.x + dxScreen * u, y: state.view.y + dyScreen * u };
        applyView();
    };
    svg.addEventListener('wheel', (e) => {
        e.preventDefault();
        const lines = e.deltaMode === 1 ? 16 : 1;
        const dx = e.deltaX * lines, dy = e.deltaY * lines;
        const mouseNotch = e.deltaMode === 1 || (dx === 0 && Math.abs(dy) >= 50 && Number.isInteger(dy));
        if (e.shiftKey) { panBy(dy || dx, 0); return; }
        if (!e.ctrlKey && !mouseNotch) { panBy(dx, dy); return; }
        const p = svg.createSVGPoint(); p.x = e.clientX; p.y = e.clientY;
        const m = p.matrixTransform(svg.getScreenCTM().inverse());
        const factor = e.ctrlKey ? Math.exp(-dy / 100) : (dy < 0 ? 1.2 : 1 / 1.2);
        zoomAt(factor, m.x, m.y);
    }, { passive: false });
    document.getElementById('zoom-fit').addEventListener('click', fit);
    // Карандаш и ластик работают в любой момент; сохраняется всё вместе кнопкой «Сохранить».
    document.getElementById('eraser-tool').addEventListener('click', () => {
        if (state.framing) return;
        if (state.lines.length === 0) { setHint('Стирать нечего: нарисованных линий на этаже нет. Линии программы (пунктир) не стираются — нарисуйте свою.'); return; }
        setTool(state.tool === 'eraser' ? null : 'eraser');
        render();
    });
    window.addEventListener('resize', render);

    const setTool = (tool) => {
        state.tool = tool;
        if (tool && tool !== 'room') state.selectedRoom = null;
        document.querySelectorAll('[data-tool]').forEach((x) => x.setAttribute('aria-pressed', String(x.dataset.tool === state.tool)));
        document.getElementById('room-tool').setAttribute('aria-pressed', String(state.tool === 'room'));
        document.getElementById('pencil-tool').setAttribute('aria-pressed', String(state.tool === 'pencil'));
        document.getElementById('eraser-tool').setAttribute('aria-pressed', String(state.tool === 'eraser'));
        // Любой инструмент закрывает правку комнаты (панель «Комната: …» сверху) — владелец 06.12.
        render();
    };
    document.querySelectorAll('[data-tool]').forEach((b) => b.addEventListener('click', () => setTool(state.tool === b.dataset.tool ? null : b.dataset.tool)));

    const startFraming = () => {
        state.framing = true; state.frame = null; setTool(null);
        frameForm.hidden = true;
        render();
    };
    document.getElementById('frame-tool').addEventListener('click', () => {
        if ((savedFrame || autoMmPerPx) && !confirm('План обрежется по рамке, устройства за ней удалятся. Продолжить?')) return;
        startFraming();
    });
    document.getElementById('frame-cancel').addEventListener('click', () => {
        if (!hasScale) { state.frame = null; frameForm.hidden = true; render(); return; }
        state.framing = false; state.frame = null; frameForm.hidden = true; render();
    });

    // Жесты: перетаскивание пустого места двигает план; щелчок без сдвига — ставит устройство;
    // в режиме рамки протяжка рисует рамку (двигать план — правой кнопкой или с пробелом).
    let gesture = null;
    let space = false;
    const pointers = new Map();
    document.addEventListener('keydown', (e) => { if (e.code === 'Space' && e.target === document.body) { space = true; e.preventDefault(); } });
    document.addEventListener('keyup', (e) => { if (e.code === 'Space') space = false; });
    svg.addEventListener('contextmenu', (e) => e.preventDefault());

    svg.addEventListener('pointerdown', (e) => {
        pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
        svg.setPointerCapture(e.pointerId);
        if (pointers.size === 2) {
            const [a, b] = [...pointers.values()];
            gesture = { type: 'pinch', dist: Math.hypot(a.x - b.x, a.y - b.y) };
            return;
        }
        const p = point(e);
        const g = e.target.closest('g[data-index]');
        const pan = e.button === 2 || e.button === 1 || space;
        const handle = e.target.closest('[data-room-handle]');
        const roomsEditable = !state.tool || state.tool === 'room';
        if (!pan && roomsEditable && !state.framing && handle && state.selectedRoom !== null) {
            gesture = { type: 'room-resize', corner: handle.dataset.roomHandle, start: p, orig: { ...state.rooms[state.selectedRoom] } };
            return;
        }
        const roomHit = e.target.closest('[data-room]');
        if (!pan && roomsEditable && !state.framing && roomHit) {
            state.selectedRoom = Number(roomHit.dataset.room);
            state.selected = null;
            gesture = { type: 'room-move', start: p, orig: { ...state.rooms[state.selectedRoom] } };
            render();
            return;
        }
        if (!pan && state.tool === 'eraser') {
            gesture = { type: 'eraser' };
            state.stroke = [[p.x, p.y]];
            return;
        }
        if (!pan && state.tool === 'pencil') {
            gesture = { type: 'pencil' };
            state.failedStroke = null;
            state.stroke = [[p.x, p.y]];
            return;
        }
        if (!pan && !state.framing && g) {
            state.selected = Number(g.dataset.index);
            const d = state.devices[state.selected];
            document.getElementById('group').value = d.group || '';
            gesture = { type: 'device', index: state.selected, moved: false };
            render();
            return;
        }
        if (!pan && state.tool === 'room') {
            gesture = { type: 'room', start: p };
            state.drawingRoom = { kind: document.getElementById('room-kind').value, x: p.x, y: p.y, w: 0, h: 0 };
            return;
        }
        if (!pan && state.framing) {
            gesture = { type: 'frame', start: p };
            state.frame = { x: p.x, y: p.y, w: 0, h: 0 };
            frameForm.hidden = true;
            render();
            return;
        }
        gesture = { type: 'pan', sx: e.clientX, sy: e.clientY, view: { ...state.view }, moved: false, place: !pan ? p : null };
    });
    svg.addEventListener('pointermove', (e) => {
        if (!gesture) return;
        if (pointers.has(e.pointerId)) pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (gesture.type === 'pinch' && pointers.size === 2) {
            const [a, b] = [...pointers.values()];
            const dist = Math.hypot(a.x - b.x, a.y - b.y);
            const c = center();
            zoomAt(dist / (gesture.dist || dist), c.x, c.y);
            gesture.dist = dist;
            return;
        }
        if (gesture.type === 'pencil' || gesture.type === 'eraser') {
            const q = point(e);
            const last = state.stroke[state.stroke.length - 1];
            if (Math.hypot(q.x - last[0], q.y - last[1]) > 2 * unit()) { state.stroke.push([q.x, q.y]); render(); }
            return;
        }
        if (gesture.type === 'room-move' || gesture.type === 'room-resize') {
            const q = point(e);
            const dx = Math.round(q.x - gesture.start.x), dy = Math.round(q.y - gesture.start.y);
            const o = gesture.orig, r = state.rooms[state.selectedRoom];
            if (gesture.type === 'room-move') {
                r.x = o.x + dx; r.y = o.y + dy;
            } else {
                const c = gesture.corner;
                const left = c.includes('w') ? Math.min(o.x + dx, o.x + o.w - 20) : o.x;
                const top = c.includes('n') ? Math.min(o.y + dy, o.y + o.h - 20) : o.y;
                const right = c.includes('e') ? Math.max(o.x + o.w + dx, o.x + 20) : o.x + o.w;
                const bottom = c.includes('s') ? Math.max(o.y + o.h + dy, o.y + 20) : o.y + o.h;
                Object.assign(r, { x: left, y: top, w: right - left, h: bottom - top });
            }
            r.x = Math.max(0, Math.min(W - r.w, r.x)); r.y = Math.max(0, Math.min(H - r.h, r.y));
            gesture.moved = true; state.dirty = true; render();
            return;
        }
        if (gesture.type === 'device') {
            Object.assign(state.devices[gesture.index], point(e));
            gesture.moved = true; state.dirty = true; render();
            return;
        }
        if (gesture.type === 'room') {
            const p = point(e); const s = gesture.start;
            Object.assign(state.drawingRoom, { x: Math.min(s.x, p.x), y: Math.min(s.y, p.y), w: Math.abs(p.x - s.x), h: Math.abs(p.y - s.y) });
            render();
            return;
        }
        if (gesture.type === 'frame') {
            const p = point(e); const s = gesture.start;
            state.frame = { x: Math.min(s.x, p.x), y: Math.min(s.y, p.y), w: Math.abs(p.x - s.x), h: Math.abs(p.y - s.y) };
            render();
            return;
        }
        if (gesture.type === 'pan') {
            const dx = e.clientX - gesture.sx, dy = e.clientY - gesture.sy;
            if (Math.abs(dx) + Math.abs(dy) > 4) { gesture.moved = true; svg.classList.add('panning'); }
            if (!gesture.moved) return;
            const u = unit();
            state.view = { ...gesture.view, x: gesture.view.x - dx * u, y: gesture.view.y - dy * u };
            applyView();
        }
    });
    const finish = (e) => {
        pointers.delete(e.pointerId);
        svg.classList.remove('panning');
        if (!gesture) return;
        const done = gesture; gesture = null;
        if (done.type === 'room-move' || done.type === 'room-resize') { render(); return; }
        if (done.type === 'eraser') {
            const stroke = state.stroke || [];
            state.stroke = null;
            const reach = 15 * unit();
            let target = -1, best = reach;
            state.lines.forEach((l, i) => {
                const d = Math.min(...stroke.map((q) => toLine(q, l.points)));
                if (d < best) { best = d; target = i; }
            });
            if (target === -1) {
                setHint('Ластиком проведите прямо по нарисованной линии. Пунктир — линия программы, её не стереть: нарисуйте свою.');
                render();
                return;
            }
            const gone = state.lines.splice(target, 1)[0];
            // Устройства, которые попали в группу только этой линией, возвращаются к программе.
            state.devices.forEach((d) => {
                if (d.byLine && d.group === gone.group && !state.lines.some((l) => l.group === gone.group && toLine([d.x, d.y], l.points) < reach)) {
                    d.group = null; d.key = null; d.byLine = false;
                }
            });
            state.dirty = true;
            render();
            setHint('Линия гр.' + gone.group + ' стёрта. Ластик включён. Не забудьте «Сохранить».');
            return;
        }
        if (done.type === 'pencil') {
            const stroke = state.stroke || [];
            state.stroke = null;
            const result = lineFromStroke(stroke);
            if (result.error) {
                state.failedStroke = stroke;
                render();
                setHint(result.error);
                return;
            }
            state.failedStroke = null;
            state.lines.push(result.line);
            state.dirty = true;
            render();
            setHint(groupReport(result.line.group));
            return;
        }
        if (done.type === 'room') {
            const r = state.drawingRoom; state.drawingRoom = null;
            if (r && r.w >= 10 && r.h >= 10) {
                // Новую комнату не выделяем: иначе выбор типа для следующей комнаты менял бы эту (владелец 06.12).
                state.rooms.push(r); state.selectedRoom = null; state.selected = null; state.dirty = true;
            }
            render();
            return;
        }
        if (done.type === 'frame') {
            const f = state.frame;
            if (!f || f.w < 20 || f.h < 20) { state.frame = null; render(); setHint('Рамка слишком маленькая — протяните мышкой от угла до угла дома.'); return; }
            if (f.w > W * 0.85 && f.h > H * 0.85
                && !confirm('Похоже, обведён весь лист. Рамка нужна только вокруг дома — по наружным стенам одного плана, без штампа и соседних чертежей. Оставить так?')) {
                state.frame = null; render(); return;
            }
            ['x', 'y', 'w', 'h'].forEach((k) => { document.getElementById('frame-' + k).value = f[k]; });
            frameForm.hidden = false;
            const size = document.getElementById('frame-size');
            if (size && autoMmPerPx) size.textContent = 'По рамке: ' + fmt(Math.round(f.w * autoMmPerPx)) + ' × ' + fmt(Math.round(f.h * autoMmPerPx)) + ' мм.';
            frameForm.querySelector('[name=length_mm]')?.focus();
            render();
            return;
        }
        if (done.type === 'pan' && !done.moved) {
            if (state.tool && kinds[state.tool] && done.place) {
                const group = parseInt(document.getElementById('group').value, 10);
                const device = { kind: state.tool, x: done.place.x, y: done.place.y, group: group >= 1 && group <= 99 ? group : null, key: null };
                // Поставили на нарисованную линию (обычно — на её конец): устройство входит в её группу.
                const near = 12 * unit();
                let line = null, best = near;
                state.lines.forEach((l) => { const d = toLine([device.x, device.y], l.points); if (d < best) { best = d; line = l; } });
                if (line && !['panel', 'riser'].includes(device.kind)) {
                    const end = line.points[line.points.length - 1];
                    if (Math.hypot(end[0] - device.x, end[1] - device.y) < near) { device.x = end[0]; device.y = end[1]; }
                    device.group = line.group; device.byLine = true;
                    if (line.key && ['lamp', 'lamp_outdoor'].includes(device.kind)) device.key = line.key;
                }
                state.devices.push(device);
                state.selected = state.devices.length - 1;
                state.dirty = true;
                if (device.byLine) { render(); setHint(groupReport(device.group)); return; }
            } else {
                state.selected = null;
                // Щелчок внутри комнаты — выбрать её (самую маленькую из подходящих).
                const p = done.place;
                let best = null;
                state.rooms.forEach((r, i) => {
                    if (p && p.x >= r.x && p.x <= r.x + r.w && p.y >= r.y && p.y <= r.y + r.h && (best === null || r.w * r.h < state.rooms[best].w * state.rooms[best].h)) best = i;
                });
                state.selectedRoom = best;
                if (best !== null) document.getElementById('room-kind').value = state.rooms[best].kind;
            }
            render();
        }
    };
    svg.addEventListener('pointerup', finish);
    svg.addEventListener('pointercancel', finish);

    // Карандаш: рисунок от руки → ровная трасса. Группа — та, через чьи значки прошла линия;
    // точки рядом со значками встают на значки, остальное упрощается и выпрямляется под прямым углом.
    const simplify = (pts, eps, keep) => {
        if (pts.length < 3) return pts.slice();
        const out = [pts[0]];
        const rec = (a, b) => {
            let idx = -1, max = 0;
            for (let i = a + 1; i < b; i++) {
                const [x1, y1] = pts[a], [x2, y2] = pts[b], [x, y] = pts[i];
                const len = Math.hypot(x2 - x1, y2 - y1) || 1;
                const d = keep.has(i) ? Infinity : Math.abs((y2 - y1) * x - (x2 - x1) * y + x2 * y1 - y2 * x1) / len;
                if (d > max) { max = d; idx = i; }
            }
            if (idx !== -1 && max > eps) { rec(a, idx); rec(idx, b); } else { out.push(pts[b]); }
        };
        rec(0, pts.length - 1);
        return out;
    };
    const toSegment = (q, a, b) => {
        const len2 = (b[0] - a[0]) ** 2 + (b[1] - a[1]) ** 2 || 1;
        const t = Math.max(0, Math.min(1, ((q[0] - a[0]) * (b[0] - a[0]) + (q[1] - a[1]) * (b[1] - a[1])) / len2));
        return Math.hypot(q[0] - (a[0] + t * (b[0] - a[0])), q[1] - (a[1] + t * (b[1] - a[1])));
    };
    const toLine = (q, pts) => {
        if (pts.length === 1) return Math.hypot(q[0] - pts[0][0], q[1] - pts[0][1]);
        let best = Infinity;
        for (let i = 1; i < pts.length; i++) best = Math.min(best, toSegment(q, pts[i - 1], pts[i]));
        return best;
    };
    const membersOf = (group) => state.devices.filter((d) => groupOf(d) === group);
    // Цвет линии: свет — красный, розетки и силовые — синий (как на листах), пустая группа — серый.
    const groupColor = (group) => {
        const m = membersOf(group);
        if (m.some((d) => !LIGHT.includes(d.kind) && !['panel', 'riser', 'junction_box'].includes(d.kind))) return '#1565c0';
        return m.some((d) => LIGHT.includes(d.kind)) ? '#c62828' : '#757575';
    };
    const groupReport = (group) => {
        const m = membersOf(group);
        const sockets = m.filter((d) => SOCKET.includes(d.kind)).length;
        const lights = m.filter((d) => LIGHT.includes(d.kind)).length;
        let text = 'Гр.' + group + ': розеток ' + sockets + ', света и выключателей ' + lights + '.';
        if (sockets > 6) text += ' Внимание: розеток больше 6 — обычно в группе до 6.';
        if (sockets > 0 && lights > 0) text += ' Внимание: свет и розетки в одной группе — по СП 256 их разводят разными линиями.';
        return text + ' Продолжайте рисовать; в конце — «Сохранить».';
    };
    const nextGroup = () => Math.max(0, ...routes.map((r) => r.group), ...state.devices.map((d) => d.group || 0), ...state.lines.map((l) => l.group)) + 1;
    // Рисунок от руки → ровная линия под прямыми углами, со значками группы.
    // Начало — щит, стояк, устройство или конец другой нарисованной линии.
    const lineFromStroke = (raw) => {
        if (raw.length < 2) return { error: 'Слишком короткая линия — проведите от щита или от устройства группы.' };
        const u = unit();
        const near = 20 * u;
        const dist = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1]);
        const closest = (pt) => raw.reduce((best, r, i) => (dist(r, pt) < best.d ? { i, d: dist(r, pt) } : best), { i: 0, d: Infinity });
        // Откуда линия.
        let anchor = null, best = near;
        state.devices.forEach((d) => {
            const dd = dist(raw[0], [d.x, d.y]) - (['panel', 'riser'].includes(d.kind) ? near / 2 : 0);
            if (dd < best) { best = dd; anchor = d; }
        });
        let group = null, key = null, start = null;
        if (anchor) {
            start = [anchor.x, anchor.y];
            if (['panel', 'riser'].includes(anchor.kind)) {
                group = nextGroup();
            } else {
                group = groupOf(anchor);
                if (!group) {
                    group = nextGroup(); anchor.group = group; anchor.byLine = true;
                } else if (!anchor.group) {
                    // Группу дала программа — закрепляем её за всеми её устройствами этажа,
                    // иначе после сохранения программа разнесла бы их по другим номерам.
                    state.devices.forEach((d) => { if (!d.group && autoGroup(d) === group) d.group = group; });
                }
                if (anchor.kind === 'switch_2') {
                    const used = state.lines.filter((l) => l.group === group && l.key && l.points[0][0] === anchor.x && l.points[0][1] === anchor.y).length;
                    key = Math.min(2, used + 1);
                } else if (anchor.key) {
                    key = anchor.key;
                }
            }
        } else {
            const from = state.lines.find((l) => l.points.some((p) => dist(p, raw[0]) < near) || toLine(raw[0], l.points) < near / 2);
            if (!from) return { error: 'Начните линию от щита (ЩР), стояка, розетки, выключателя или светильника — или от другой нарисованной линии.' };
            group = from.group; key = from.key;
            let bp = from.points[0];
            from.points.forEach((p) => { if (dist(p, raw[0]) < dist(bp, raw[0])) bp = p; });
            start = dist(bp, raw[0]) < near ? bp : raw[0].map(Math.round);
        }
        // Какие значки задела линия (кроме щита, стояка и начала).
        const touched = state.devices.filter((d) => d !== anchor && !['panel', 'riser'].includes(d.kind) && closest([d.x, d.y]).d < near);
        const pts = raw.map((r) => [r[0], r[1]]);
        const keep = new Set([0, pts.length - 1]);
        touched.forEach((d) => { const c = closest([d.x, d.y]); pts[c.i] = [d.x, d.y]; keep.add(c.i); });
        pts[0] = start;
        const simple = simplify(pts, 10 * u, keep);
        const isDevice = (pt) => (pt[0] === start[0] && pt[1] === start[1]) || touched.some((d) => d.x === pt[0] && d.y === pt[1]);
        const out = [simple[0]];
        for (let i = 1; i < simple.length; i++) {
            const last = out[out.length - 1], p = simple[i];
            if (isDevice(p)) {
                if (last[0] !== p[0] && last[1] !== p[1]) out.push(Math.abs(p[0] - last[0]) >= Math.abs(p[1] - last[1]) ? [p[0], last[1]] : [last[0], p[1]]);
                out.push([p[0], p[1]]);
            } else {
                out.push(Math.abs(p[0] - last[0]) >= Math.abs(p[1] - last[1]) ? [p[0], last[1]] : [last[0], p[1]]);
            }
        }
        // Мелкие ступеньки (дрожание руки) выравниваем, повторы и точки посреди прямой убираем.
        const tol = 12 * u;
        for (let pass = 0; pass < 3; pass++) {
            for (let i = 1; i < out.length; i++) {
                const a = out[i - 1], b = out[i];
                for (const k of [0, 1]) {
                    if (a[k] !== b[k] && Math.abs(a[k] - b[k]) < tol) {
                        if (isDevice(b) && !isDevice(a)) a[k] = b[k]; else if (!isDevice(b)) b[k] = a[k];
                    }
                }
            }
        }
        const clean = [];
        out.forEach((p) => {
            const b = clean[clean.length - 1];
            if (b && b[0] === p[0] && b[1] === p[1]) return;
            const a = clean[clean.length - 2];
            if (a && b && !isDevice(b) && ((a[0] === b[0] && b[0] === p[0]) || (a[1] === b[1] && b[1] === p[1]))) clean.pop();
            clean.push([Math.round(p[0]), Math.round(p[1])]);
        });
        if (clean.length < 2) return { error: 'Слишком короткая линия — проведите от щита или от устройства группы.' };
        touched.forEach((d) => {
            d.group = group; d.byLine = true;
            if (key && ['lamp', 'lamp_outdoor'].includes(d.kind)) d.key = key;
        });
        return { line: { group, key, points: clean } };
    };
    document.getElementById('pencil-tool').addEventListener('click', () => {
        if (state.framing) return;
        setTool(state.tool === 'pencil' ? null : 'pencil');
        render();
    });

    const removeSelected = () => {
        if (state.selected !== null) {
            state.devices.splice(state.selected, 1); state.selected = null; state.dirty = true; render();
        } else if (state.selectedRoom !== null) {
            state.rooms.splice(state.selectedRoom, 1); state.selectedRoom = null; state.dirty = true; render();
        }
    };
    document.getElementById('room-tool').addEventListener('click', () => setTool(state.tool === 'room' ? null : 'room'));
    document.getElementById('room-edit-kind').addEventListener('change', (e) => {
        if (state.selectedRoom === null) return;
        state.rooms[state.selectedRoom].kind = e.target.value; state.dirty = true; render();
    });
    document.getElementById('room-delete').addEventListener('click', () => {
        if (state.selectedRoom === null) return;
        state.rooms.splice(state.selectedRoom, 1); state.selectedRoom = null; state.dirty = true; render();
    });
    document.getElementById('room-kind').addEventListener('change', (e) => {
        if (state.selectedRoom === null) return;
        state.rooms[state.selectedRoom].kind = e.target.value; state.dirty = true; render();
    });
    document.getElementById('delete').addEventListener('click', removeSelected);
    document.addEventListener('keydown', (e) => {
        if ((e.key === 'Delete' || e.key === 'Backspace') && e.target === document.body) { e.preventDefault(); removeSelected(); }
        if (e.key === 'Escape') {
            state.failedStroke = null;
            state.stroke = null;
            state.selectedRoom = null;
            setTool(null); state.selected = null; render();
        }
        const arrows = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
        if (arrows[e.key] && e.target === document.body) {
            e.preventDefault();
            const r = svg.getBoundingClientRect();
            panBy(arrows[e.key][0] * r.width / 6, arrows[e.key][1] * r.height / 6);
        }
    });
    document.getElementById('group').addEventListener('change', (e) => {
        if (state.selected === null) return;
        const g = parseInt(e.target.value, 10);
        state.devices[state.selected].group = g >= 1 && g <= 99 ? g : null; state.dirty = true; render();
    });

    // Линии по группам — так их хранит сервер: у группы на этаже может быть несколько линий.
    const linesByGroup = () => {
        const byGroup = new Map();
        state.lines.forEach((l) => { if (!byGroup.has(l.group)) byGroup.set(l.group, []); byGroup.get(l.group).push(l.points); });
        return [...byGroup.entries()].map(([group, lines]) => ({ group, lines }));
    };
    const save = async () => {
        const button = document.getElementById('save');
        button.disabled = true;
        try {
            const response = await fetch(@json(route('design.floors.layout', $floor)), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                body: JSON.stringify({ devices: state.devices.map(({ kind, x, y, group, key }) => ({ kind, x, y, group: group || null, key: key || null })), rooms: state.rooms, routes: linesByGroup() }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                setHint(data.errors ? Object.values(data.errors)[0][0] : 'Не сохранилось, попробуйте ещё раз.');
                return;
            }
            state.dirty = false;
            setHint('Сохранено: ' + data.saved + ' устройств. Пересчитываю трассы…');
            // Трассы и группы считает сервер — перезагружаем страницу с тем же приближением.
            try { sessionStorage.setItem('floor-view-{{ $floor->id }}', JSON.stringify(state.view)); } catch (e) {}
            window.location.reload();
        } catch (err) {
            setHint('Нет связи с сервером — расстановка не сохранена, попробуйте ещё раз.');
        } finally {
            button.disabled = false;
        }
    };
    document.getElementById('save').addEventListener('click', save);
    window.addEventListener('beforeunload', (e) => { if (state.dirty) { e.preventDefault(); e.returnValue = ''; } });

    // Если рамка уже есть — сразу приближаем к дому; после сохранения — то же приближение, что было.
    let restored = null;
    try { restored = JSON.parse(sessionStorage.getItem('floor-view-{{ $floor->id }}') || 'null'); sessionStorage.removeItem('floor-view-{{ $floor->id }}'); } catch (e) {}
    if (restored && restored.w > 0) {
        state.view = restored;
    } else if (savedFrame) {
        const m = Math.max(savedFrame.w, savedFrame.h) * 0.08;
        state.view = { x: savedFrame.x - m, y: savedFrame.y - m, w: savedFrame.w + 2 * m, h: savedFrame.h + 2 * m };
    }
    applyView();
})();
</script>
@endpush
