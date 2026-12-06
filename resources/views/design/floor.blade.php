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
        .palette button { justify-content:flex-start; gap:6px; min-height:32px; font-size:13px; padding:0 8px; }
        .palette button[aria-pressed="true"] { outline:3px solid var(--ink); }
        .palette .mark { display:inline-flex; min-width:28px; justify-content:center; border-radius:6px; background:#fff; color:var(--ink); font-size:11px; padding:1px 3px; }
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
            .palette button { flex:none; height:36px; min-height:36px; }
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
            <button type="button" class="secondary" id="pencil-tool" @disabled(! $floor->hasScale())><span class="mark">✏</span>Трасса карандашом</button>
            <button type="button" class="secondary" id="frame-tool" data-frame="1"><span class="mark">▭</span>{{ $floor->hasDrawingScale() ? 'Обрезать лишнее' : ($floor->hasScale() ? 'Рамка и размеры' : 'Обвести дом') }}</button>
            @foreach ($kinds as $kind)
                <button type="button" class="secondary" data-tool="{{ $kind->value }}" @disabled(! $floor->hasScale())><span class="mark">{{ $kind->mark() }}</span>{{ $kind->label() }}</button>
            @endforeach
            <div style="display:flex;gap:4px;align-items:center">
                <button type="button" class="secondary" id="room-tool" style="flex:1" @disabled(! $floor->hasScale())><span class="mark">⬚</span>Комната</button>
                <select id="room-kind" aria-label="Тип комнаты" style="flex:1;min-width:0">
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
                <button type="button" class="secondary small" data-pan="-1,0" aria-label="Сдвинуть план влево">←</button>
                <button type="button" class="secondary small" data-pan="0,-1" aria-label="Сдвинуть план вверх">↑</button>
                <button type="button" class="secondary small" data-pan="0,1" aria-label="Сдвинуть план вниз">↓</button>
                <button type="button" class="secondary small" data-pan="1,0" aria-label="Сдвинуть план вправо">→</button>
                <button type="button" class="secondary small" id="zoom-out" aria-label="Отдалить">−</button>
                <button type="button" class="secondary small" id="zoom-in" aria-label="Приблизить">+</button>
                <button type="button" class="secondary small" id="zoom-fit">Весь план</button>
                <button type="button" class="secondary small" id="routes-edit">✏ Править трассы</button>
                <button type="button" class="secondary small" id="eraser-tool">Ластик</button>
                <span id="group-pick" style="display:none"></span>
                <span id="route-tools" style="display:none">
                    <button type="button" class="small" id="route-save">Сохранить трассу</button>
                    <button type="button" class="secondary small" id="route-pencil">Карандашом</button>
                    <button type="button" class="secondary small" id="route-draw">По точкам</button>
                    <button type="button" class="secondary small" id="route-auto">Автоматическая</button>
                    <button type="button" class="secondary small" id="route-cancel">Отмена</button>
                </span>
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
        // Правка трассы группы: {group, points, drawing}; points — ломаная в пикселях плана.
        routeEdit: null,
        tool: null, selected: null, dirty: false,
        framing: !hasScale, frame: null,
        view: { x: 0, y: 0, w: W, h: H },
    };
    const svg = document.getElementById('plan');
    const layer = document.getElementById('device-layer');
    const frameLayer = document.getElementById('frame-layer');
    const roomLayer = document.getElementById('room-layer');
    const roomLabels = @json(collect($roomKinds)->mapWithKeys(fn ($k) => [$k->value => $k->label()]));
    const hint = document.getElementById('hint');
    const frameForm = document.getElementById('frame-form');
    const NS = 'http://www.w3.org/2000/svg';
    const colors = @json($groupColors);
    // Трассы групп по последней сохранённой расстановке (считает сервер); после правок — до сохранения скрыты.
    const routes = @json($routes);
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
            hint.textContent = 'Ластик: проведите по своей трассе (с пометкой ✎) — она сотрётся, вернётся трасса программы. Выключить — Esc или «Ластик».';
            return;
        }
        if (t === 'pencil' || (state.routeEdit && state.routeEdit.pencil)) {
            hint.textContent = 'Нарисуйте трассу пальцем или мышкой, как карандашом: от щита через розетки или светильники группы. Программа сама выровняет линию и поставит её на значки.';
            return;
        }
        if (state.routeEdit) {
            hint.textContent = state.routeEdit.drawing
                ? 'Гр.' + state.routeEdit.group + ': щёлкайте от щита через устройства — линия идёт под прямым углом (Alt — под любым). Закончить — Enter или двойной щелчок.'
                : 'Гр.' + state.routeEdit.group + ': тяните точки изгибов. Двойной щелчок по линии — новая точка, по точке — убрать её. Потом «Сохранить трассу».';
            return;
        }
        hint.textContent = state.framing
            ? (autoMmPerPx
                ? (state.frame ? 'Рамка есть — нажмите «Готово», лишнее обрежется. Нарисовать заново — протяните мышкой ещё раз.'
                    : 'Обведите рамкой нужный план (без соседних чертежей и штампа): зажмите мышку в углу и протяните до противоположного. Двигать план — стрелки ← ↑ ↓ → или правой кнопкой мыши.')
                : state.frame ? 'Рамка есть. Впишите длину и ширину дома ниже и нажмите «Готово». Нарисовать заново — просто протяните мышкой ещё раз.'
                : 'Шаг 1. Обведите рамкой ТОЛЬКО дом — по наружным стенам нужного плана (не весь лист): зажмите мышку в углу стены и протяните до противоположного угла. Двигать план — стрелки ← ↑ ↓ → вверху или правой кнопкой мыши.')
            : t === 'room' ? 'Протяните рамку по стенам комнаты — тип выбран рядом с кнопкой «Комната». Щелчок внутри комнаты выбирает её, Delete удаляет.'
            : t ? 'Щёлкайте по плану, где стоит «' + kinds[t].label + '». Колесо — приблизить; двигать план — перетащить мышкой, стрелки ← ↑ ↓ → или два пальца на тачпаде.'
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
        svg.classList.toggle('pencil', state.tool === 'pencil' || !!(state.routeEdit && state.routeEdit.pencil));
        svg.classList.toggle('eraser', state.tool === 'eraser');
        routeLayer.replaceChildren();
        const polyline = (pts) => pts.map((p) => p[0] + ',' + p[1]).join(' ');
        if (!state.dirty && !state.framing) {
            routes.forEach((r, i) => {
                const editing = state.routeEdit && state.routeEdit.group === r.group;
                if (editing) return;
                const line = el('polyline', { points: polyline(r.points), fill: 'none', stroke: r.color, 'stroke-width': 2.5 * u, 'stroke-opacity': state.routeEdit ? 0.3 : 0.85, 'stroke-linejoin': 'round', 'data-route': i, style: 'cursor:pointer' });
                // Широкая невидимая полоса — чтобы по линии было легко попасть мышкой.
                const hit = el('polyline', { points: polyline(r.points), fill: 'none', stroke: 'transparent', 'stroke-width': 12 * u, 'data-route': i, style: 'cursor:pointer' });
                routeLayer.append(line, hit);
                const s0 = r.points[1] || r.points[0];
                const label = el('text', { x: s0[0] + 12 * u, y: s0[1] - 12 * u, 'font-size': 11 * u, 'font-family': 'sans-serif', 'font-weight': 700, fill: r.color });
                label.textContent = 'гр.' + r.group + (r.manual ? ' ✎' : '');
                routeLayer.append(label);
            });
        }
        if (state.routeEdit) {
            const re = state.routeEdit;
            if (re.points.length > 0) {
                routeLayer.append(el('polyline', { points: polyline(re.points), fill: 'none', stroke: '#000', 'stroke-width': 3 * u, 'stroke-linejoin': 'round', 'data-edit-line': 1 }));
                routeLayer.append(el('polyline', { points: polyline(re.points), fill: 'none', stroke: 'transparent', 'stroke-width': 12 * u, 'data-edit-line': 1, style: 'cursor:copy' }));
            }
            re.points.forEach((p, i) => {
                routeLayer.append(el('rect', { x: p[0] - 5 * u, y: p[1] - 5 * u, width: 10 * u, height: 10 * u, fill: '#fff', stroke: '#000', 'stroke-width': 1.5 * u, 'data-handle': i, style: 'cursor:move' }));
            });
        }
        if (state.failedStroke && state.failedStroke.length > 1) {
            routeLayer.append(el('polyline', { points: polyline(state.failedStroke), fill: 'none', stroke: '#f57c00', 'stroke-width': 2 * u, 'stroke-dasharray': (6 * u) + ' ' + (4 * u), 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }));
        }
        if (state.stroke && state.stroke.length > 1) {
            routeLayer.append(el('polyline', { points: polyline(state.stroke), fill: 'none', stroke: state.tool === 'eraser' ? '#9e9e9e' : '#f57c00', 'stroke-width': 3 * u, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'stroke-opacity': 0.8 }));
        }
        document.getElementById('route-tools').style.display = state.routeEdit ? 'contents' : 'none';
        roomLayer.replaceChildren();
        [...state.rooms, ...(state.drawingRoom ? [state.drawingRoom] : [])].forEach((r, i) => {
            const selected = i === state.selectedRoom;
            roomLayer.append(el('rect', { x: r.x, y: r.y, width: r.w, height: r.h, fill: selected ? 'rgba(46,125,50,0.12)' : 'rgba(46,125,50,0.04)', stroke: '#2e7d32', 'stroke-width': (selected ? 2.5 : 1.5) * u, 'stroke-dasharray': (6 * u) + ' ' + (4 * u) }));
            const label = el('text', { x: r.x + 5 * u, y: r.y + 14 * u, 'font-size': 12 * u, 'font-family': 'sans-serif', fill: '#2e7d32', 'font-weight': 600 });
            label.textContent = roomLabels[r.kind] || r.kind;
            roomLayer.append(label);
        });
        layer.replaceChildren();
        state.devices.forEach((d, i) => {
            const g = el('g', { 'data-index': i });
            g.append(el('circle', { cx: d.x, cy: d.y, r: R, fill: d.group ? colors[(d.group - 1) % colors.length] : '#455a64', 'fill-opacity': 0.9, stroke: i === state.selected ? '#000' : '#fff', 'stroke-width': (i === state.selected ? 3 : 1.5) * u }));
            const t = el('text', { x: d.x, y: d.y + 3.2 * u, 'text-anchor': 'middle', 'font-size': 8.5 * u, 'font-family': 'sans-serif', 'font-weight': 600, fill: '#fff', 'pointer-events': 'none' });
            t.textContent = (kinds[d.kind]?.mark || '?') + (d.group ? d.group : '');
            const title = el('title', {});
            title.textContent = (kinds[d.kind]?.label || d.kind) + (d.group ? ', группа ' + d.group : '');
            g.append(t, title);
            layer.append(g);
        });
        document.getElementById('delete').disabled = state.selected === null && state.selectedRoom === null;
        setHint();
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
    document.querySelectorAll('[data-pan]').forEach((b) => b.addEventListener('click', () => {
        const [x, y] = b.dataset.pan.split(',').map(Number);
        const r = svg.getBoundingClientRect();
        panBy(x * r.width / 3, y * r.height / 3);
    }));
    document.getElementById('zoom-in').addEventListener('click', () => { const c = center(); zoomAt(1.4, c.x, c.y); });
    document.getElementById('zoom-out').addEventListener('click', () => { const c = center(); zoomAt(1 / 1.4, c.x, c.y); });
    document.getElementById('zoom-fit').addEventListener('click', fit);
    // «Править трассы» — сразу карандаш (владелец 06.12): рисуешь линию — она выравнивается
    // и сохраняется сама; группа определяется по рисунку.
    document.getElementById('routes-edit').addEventListener('click', () => {
        if (state.framing) return;
        if (state.dirty) { setHint('Сначала нажмите «Сохранить» справа — программа пересчитает группы и покажет трассы.'); return; }
        if (routes.length === 0) { setHint('Трасс пока нет: поставьте щит и устройства и нажмите «Сохранить».'); return; }
        state.routeEdit = null;
        setTool(state.tool === 'pencil' ? null : 'pencil');
        render();
    });
    document.getElementById('eraser-tool').addEventListener('click', () => {
        if (state.framing) return;
        if (!routes.some((r) => r.manual)) { setHint('Стирать нечего: своих трасс (с пометкой ✎) на этаже нет.'); return; }
        state.routeEdit = null;
        setTool(state.tool === 'eraser' ? null : 'eraser');
        render();
    });
    window.addEventListener('resize', render);

    const setTool = (tool) => {
        state.tool = tool;
        document.querySelectorAll('[data-tool]').forEach((x) => x.setAttribute('aria-pressed', String(x.dataset.tool === state.tool)));
        document.getElementById('room-tool').setAttribute('aria-pressed', String(state.tool === 'room'));
        document.getElementById('pencil-tool').setAttribute('aria-pressed', String(state.tool === 'pencil'));
        document.getElementById('routes-edit').setAttribute('aria-pressed', String(state.tool === 'pencil'));
        document.getElementById('eraser-tool').setAttribute('aria-pressed', String(state.tool === 'eraser'));
        setHint();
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
        if (!pan && state.tool === 'eraser') {
            gesture = { type: 'eraser' };
            state.stroke = [[p.x, p.y]];
            return;
        }
        if (!pan && (state.tool === 'pencil' || (state.routeEdit && state.routeEdit.pencil))) {
            if (state.dirty) { setHint('Сначала сохраните расстановку — трассы считаются по сохранённой.'); return; }
            gesture = { type: 'pencil' };
            state.failedStroke = null;
            hideGroupPick();
            state.stroke = [[p.x, p.y]];
            return;
        }
        if (!pan && state.routeEdit && !state.routeEdit.drawing && e.target.dataset.handle !== undefined) {
            gesture = { type: 'handle', index: Number(e.target.dataset.handle) };
            return;
        }
        if (!pan && !state.routeEdit && !state.tool && !state.framing && e.target.dataset.route !== undefined) {
            const r = routes[Number(e.target.dataset.route)];
            state.routeEdit = { group: r.group, points: r.points.map((q) => [q[0], q[1]]), drawing: false };
            state.selected = null; state.selectedRoom = null;
            render();
            return;
        }
        if (state.routeEdit && !pan) {
            // В правке трассы устройства не двигаем: щелчок — пустое место (сдвиг плана или точка трассы).
            gesture = { type: 'pan', sx: e.clientX, sy: e.clientY, view: { ...state.view }, moved: false, place: p, alt: e.altKey };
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
        if (gesture.type === 'handle') {
            const pts = state.routeEdit.points;
            const q = point(e);
            // Прилипание к соседним точкам — чтобы линии шли ровно по горизонтали и вертикали.
            const snap = 8 * unit();
            [pts[gesture.index - 1], pts[gesture.index + 1]].forEach((n) => {
                if (!n) return;
                if (Math.abs(q.x - n[0]) < snap) q.x = n[0];
                if (Math.abs(q.y - n[1]) < snap) q.y = n[1];
            });
            pts[gesture.index] = [q.x, q.y];
            render();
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
    // Удачный рисунок сразу сохраняем: после перезагрузки трасса видна с пометкой ✎, карандаш остаётся включённым.
    const saveStroke = (result) => {
        state.failedStroke = null;
        hideGroupPick();
        state.routeEdit = { group: result.group, points: result.points, drawing: false, pencil: false, fromPencil: true };
        render();
        setHint('Гр.' + result.group + ': линия выровнена, сохраняю…');
        routeRequest('PUT', { points: result.points });
    };
    const groupPick = document.getElementById('group-pick');
    const hideGroupPick = () => { groupPick.style.display = 'none'; groupPick.replaceChildren(); };
    const showGroupPick = (stroke) => {
        groupPick.replaceChildren();
        routes.forEach((r) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'secondary small';
            b.style.color = r.color;
            b.style.fontWeight = '700';
            b.textContent = 'гр.' + r.group;
            b.title = r.color === '#c62828' ? 'освещение' : 'розетки и силовые';
            b.addEventListener('click', () => {
                const result = cleanStroke(stroke, r.group);
                if (result) saveStroke(result); else setHint('Не получилось выровнять линию для гр.' + r.group + ' — нарисуйте её ещё раз от щита.');
            });
            groupPick.append(b);
        });
        groupPick.style.display = 'contents';
        setHint('Не понял, чья это линия. Нажмите номер группы (красные — свет, синие — розетки) или нарисуйте заново.');
    };
    const finish = (e) => {
        pointers.delete(e.pointerId);
        svg.classList.remove('panning');
        if (!gesture) return;
        const done = gesture; gesture = null;
        if (done.type === 'handle') return;
        if (done.type === 'eraser') {
            const stroke = state.stroke || [];
            state.stroke = null;
            const seg = (q, a, b) => {
                const len2 = (b[0] - a[0]) ** 2 + (b[1] - a[1]) ** 2 || 1;
                const t = Math.max(0, Math.min(1, ((q[0] - a[0]) * (b[0] - a[0]) + (q[1] - a[1]) * (b[1] - a[1])) / len2));
                return Math.hypot(q[0] - (a[0] + t * (b[0] - a[0])), q[1] - (a[1] + t * (b[1] - a[1])));
            };
            const away = (r) => Math.min(...stroke.map((q) => {
                let best = Infinity;
                for (let i = 1; i < r.points.length; i++) best = Math.min(best, seg(q, r.points[i - 1], r.points[i]));
                return best;
            }));
            const reach = 15 * unit();
            let target = null, best = reach;
            routes.forEach((r) => { if (r.manual && away(r) < best) { best = away(r); target = r; } });
            if (!target) {
                setHint(routes.some((r) => away(r) < reach)
                    ? 'Это трасса программы — её не стереть: по ней считается кабель. Нарисуйте свою поверх карандашом.'
                    : 'Ластиком проведите прямо по своей линии (с пометкой ✎).');
                render();
                return;
            }
            state.routeEdit = { group: target.group, points: [], drawing: false, pencil: false, fromEraser: true };
            setHint('Гр.' + target.group + ': стираю вашу трассу…');
            routeRequest('DELETE', null);
            return;
        }
        if (done.type === 'pencil') {
            const stroke = state.stroke || [];
            state.stroke = null;
            const result = cleanStroke(stroke, state.routeEdit ? state.routeEdit.group : null);
            if (!result) {
                // Не понял, чья линия: рисунок остаётся пунктиром, владелец выбирает группу кнопкой.
                state.failedStroke = stroke;
                showGroupPick(stroke);
                render();
                return;
            }
            saveStroke(result);
            return;
        }
        if (done.type === 'pan' && !done.moved && state.routeEdit && state.routeEdit.drawing && done.place) {
            const pts = state.routeEdit.points;
            let q = [done.place.x, done.place.y];
            // Прилипание к устройству рядом (щит, розетка…), иначе — под прямым углом к прошлой точке.
            const near = state.devices.find((d) => Math.hypot(d.x - q[0], d.y - q[1]) < 10 * unit());
            if (near) {
                q = [near.x, near.y];
            } else if (pts.length > 0 && !done.alt) {
                const last = pts[pts.length - 1];
                if (Math.abs(q[0] - last[0]) > Math.abs(q[1] - last[1])) q[1] = last[1]; else q[0] = last[0];
            }
            const last = pts[pts.length - 1];
            if (!last || last[0] !== q[0] || last[1] !== q[1]) pts.push(q);
            render();
            return;
        }
        if (done.type === 'pan' && state.routeEdit) return;
        if (done.type === 'room') {
            const r = state.drawingRoom; state.drawingRoom = null;
            if (r && r.w >= 10 && r.h >= 10) {
                state.rooms.push(r); state.selectedRoom = state.rooms.length - 1; state.selected = null; state.dirty = true;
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
                state.devices.push({ kind: state.tool, x: done.place.x, y: done.place.y, group: group >= 1 && group <= 99 ? group : null });
                state.selected = state.devices.length - 1;
                state.dirty = true;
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

    // Двойной щелчок: по точке — убрать её, по линии — добавить точку; в рисовании — закончить.
    svg.addEventListener('dblclick', (e) => {
        const re = state.routeEdit;
        if (!re) return;
        e.preventDefault();
        if (re.drawing) {
            re.drawing = false; render(); return;
        }
        if (e.target.dataset.handle !== undefined) {
            if (re.points.length > 2) re.points.splice(Number(e.target.dataset.handle), 1);
            render(); return;
        }
        if (e.target.dataset.editLine !== undefined) {
            const q = point(e);
            let best = 1, bestD = Infinity;
            for (let i = 1; i < re.points.length; i++) {
                const [a, b] = [re.points[i - 1], re.points[i]];
                const len2 = (b[0] - a[0]) ** 2 + (b[1] - a[1]) ** 2 || 1;
                const t = Math.max(0, Math.min(1, ((q.x - a[0]) * (b[0] - a[0]) + (q.y - a[1]) * (b[1] - a[1])) / len2));
                const d = Math.hypot(q.x - (a[0] + t * (b[0] - a[0])), q.y - (a[1] + t * (b[1] - a[1])));
                if (d < bestD) { bestD = d; best = i; }
            }
            re.points.splice(best, 0, [q.x, q.y]);
            render();
        }
    });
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
    const cleanStroke = (raw, forcedGroup) => {
        if (raw.length < 2) return null;
        const u = unit();
        const near = 20 * u;
        const dist = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1]);
        const closest = (pt) => raw.reduce((best, r, i) => (dist(r, pt) < best.d ? { i, d: dist(r, pt) } : best), { i: 0, d: Infinity });
        // Чья трасса: та, на которую рисунок похож больше всего — среднее расстояние от точек
        // рисунка до её линии наименьшее (трассы разных групп часто идут рядом от одного щита).
        const toSegment = (q, a, b) => {
            const len2 = (b[0] - a[0]) ** 2 + (b[1] - a[1]) ** 2 || 1;
            const t = Math.max(0, Math.min(1, ((q[0] - a[0]) * (b[0] - a[0]) + (q[1] - a[1]) * (b[1] - a[1])) / len2));
            return Math.hypot(q[0] - (a[0] + t * (b[0] - a[0])), q[1] - (a[1] + t * (b[1] - a[1])));
        };
        const toRoute = (q, r) => {
            let best = Infinity;
            for (let i = 1; i < r.points.length; i++) best = Math.min(best, toSegment(q, r.points[i - 1], r.points[i]));
            return r.points.length === 1 ? dist(q, r.points[0]) : best;
        };
        // Чья трасса: группа значка, до которого рисунок дошёл последним (у щита трассы всех
        // групп идут рядом, а конец рисунка — у своего значка). Рисовать можно и часть трассы.
        // Нет значка рядом с рисунком — группа той трассы, на которую рисунок похож больше всего.
        const groupOf = (d) => routes.find((r) => r.points.some((pt) => pt[0] === d.x && pt[1] === d.y));
        let route = null, lastIndex = -1;
        state.devices.forEach((d) => {
            if (d.kind === 'panel') return;
            const r = groupOf(d);
            if (!r || (forcedGroup !== null && r.group !== forcedGroup)) return;
            const c = closest([d.x, d.y]);
            if (c.d < near && c.i > lastIndex) { lastIndex = c.i; route = r; }
        });
        // Рисунок кончается прямо у значка — берём его (рядом может стоять значок другой группы).
        const end = raw[raw.length - 1];
        let endBest = near;
        state.devices.forEach((d) => {
            if (d.kind === 'panel') return;
            const r = groupOf(d);
            if (!r || (forcedGroup !== null && r.group !== forcedGroup)) return;
            if (dist(end, [d.x, d.y]) < endBest) { endBest = dist(end, [d.x, d.y]); route = r; }
        });
        if (!route) {
            let bestScore = Infinity;
            routes.forEach((r) => {
                if (forcedGroup !== null && r.group !== forcedGroup) return;
                const there = raw.reduce((sum, q) => sum + toRoute(q, r), 0) / raw.length;
                if (there < bestScore) { bestScore = there; route = r; }
            });
            if (!route || (forcedGroup === null && bestScore > near)) return null;
        }
        // Значки группы — устройства, стоящие в её трассе.
        const devices = state.devices.filter((d) => route.points.some((pt) => pt[0] === d.x && pt[1] === d.y)).map((d) => [d.x, d.y]);
        const pts = raw.map((r) => [r[0], r[1]]);
        const keep = new Set([0, pts.length - 1]);
        devices.forEach((d) => {
            const c = closest(d);
            if (c.d < near) { pts[c.i] = d; keep.add(c.i); }
        });
        // Начало — всегда у щита (стояка) этой группы.
        const start = route.points[0];
        let keepAll = keep;
        if (dist(pts[0], start) < near * 1.5) {
            pts[0] = start;
        } else {
            pts.unshift(start);
            keepAll = new Set([0, ...[...keep].map((i) => i + 1)]);
        }
        const simple = simplify(pts, 10 * u, keepAll);
        // Под прямым углом: каждый отрезок — по горизонтали или вертикали; к значку — уголком.
        const out = [simple[0]];
        const isDevice = (pt) => devices.some((d) => d[0] === pt[0] && d[1] === pt[1]) || (pt[0] === start[0] && pt[1] === start[1]);
        for (let i = 1; i < simple.length; i++) {
            const last = out[out.length - 1], p = simple[i];
            if (isDevice(p)) {
                if (last[0] !== p[0] && last[1] !== p[1]) out.push(Math.abs(p[0] - last[0]) >= Math.abs(p[1] - last[1]) ? [p[0], last[1]] : [last[0], p[1]]);
                out.push([p[0], p[1]]);
            } else {
                out.push(Math.abs(p[0] - last[0]) >= Math.abs(p[1] - last[1]) ? [p[0], last[1]] : [last[0], p[1]]);
            }
        }
        // Чистовая: мелкие ступеньки (дрожание руки у значка) выравниваем по соседней точке,
        // повторы и точки посреди прямой убираем, хвост после последнего значка обрезаем.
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
        let lastDevice = 0;
        out.forEach((p, i) => { if (isDevice(p)) lastDevice = i; });
        const trimmed = out.slice(0, lastDevice + 1);
        const clean = [];
        trimmed.forEach((p) => {
            const b = clean[clean.length - 1];
            if (b && b[0] === p[0] && b[1] === p[1]) return;
            const a = clean[clean.length - 2];
            if (a && b && !isDevice(b) && ((a[0] === b[0] && b[0] === p[0]) || (a[1] === b[1] && b[1] === p[1]))) clean.pop();
            clean.push(p);
        });
        return clean.length >= 2 ? { group: route.group, points: clean } : null;
    };
    document.getElementById('pencil-tool').addEventListener('click', () => {
        state.routeEdit = null;
        setTool(state.tool === 'pencil' ? null : 'pencil');
        render();
    });
    document.getElementById('route-pencil').addEventListener('click', () => { state.routeEdit.pencil = true; state.routeEdit.points = []; render(); });

    const routeRequest = async (method, body) => {
        const group = state.routeEdit.group;
        const response = await fetch(@json(url('/design-floors/'.$floor->id.'/routes')) + '/' + group, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: body ? JSON.stringify(body) : undefined,
        });
        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            setHint(data.errors ? Object.values(data.errors)[0][0] : 'Не сохранилось, попробуйте ещё раз.');
            return;
        }
        try {
            sessionStorage.setItem('floor-view-{{ $floor->id }}', JSON.stringify(state.view));
            // Рисовали карандашом — после перезагрузки карандаш остаётся включённым для следующей группы.
            if (state.routeEdit.fromPencil && method === 'PUT') sessionStorage.setItem('floor-pencil-{{ $floor->id }}', '1');
            if (state.routeEdit.fromEraser) sessionStorage.setItem('floor-eraser-{{ $floor->id }}', '1');
        } catch (err) {}
        window.location.reload();
    };
    document.getElementById('route-save').addEventListener('click', () => {
        if (state.routeEdit.points.length < 2) { setHint('Нужно хотя бы две точки трассы.'); return; }
        routeRequest('PUT', { points: state.routeEdit.points });
    });
    document.getElementById('route-draw').addEventListener('click', () => { state.routeEdit.points = []; state.routeEdit.drawing = true; render(); });
    document.getElementById('route-auto').addEventListener('click', () => {
        if (confirm('Вернуть трассу, которую ведёт программа? Ваша трасса этой группы удалится.')) routeRequest('DELETE', null);
    });
    document.getElementById('route-cancel').addEventListener('click', () => { state.routeEdit = null; render(); });

    const removeSelected = () => {
        if (state.routeEdit) return;
        if (state.selected !== null) {
            state.devices.splice(state.selected, 1); state.selected = null; state.dirty = true; render();
        } else if (state.selectedRoom !== null) {
            state.rooms.splice(state.selectedRoom, 1); state.selectedRoom = null; state.dirty = true; render();
        }
    };
    document.getElementById('room-tool').addEventListener('click', () => setTool(state.tool === 'room' ? null : 'room'));
    document.getElementById('room-kind').addEventListener('change', (e) => {
        if (state.selectedRoom === null) return;
        state.rooms[state.selectedRoom].kind = e.target.value; state.dirty = true; render();
    });
    document.getElementById('delete').addEventListener('click', removeSelected);
    document.addEventListener('keydown', (e) => {
        if ((e.key === 'Delete' || e.key === 'Backspace') && e.target === document.body) { e.preventDefault(); removeSelected(); }
        if (e.key === 'Enter' && state.routeEdit && state.routeEdit.drawing) { state.routeEdit.drawing = false; render(); return; }
        if (e.key === 'Escape') {
            state.failedStroke = null;
            hideGroupPick();
            if (state.routeEdit) { state.routeEdit = null; render(); return; }
            state.stroke = null;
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

    const save = async () => {
        const button = document.getElementById('save');
        button.disabled = true;
        try {
            const response = await fetch(@json(route('design.floors.layout', $floor)), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                body: JSON.stringify({ devices: state.devices, rooms: state.rooms }),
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
    let pencilAgain = false;
    try { pencilAgain = sessionStorage.getItem('floor-pencil-{{ $floor->id }}') === '1'; sessionStorage.removeItem('floor-pencil-{{ $floor->id }}'); } catch (e) {}
    let eraserAgain = false;
    try { eraserAgain = sessionStorage.getItem('floor-eraser-{{ $floor->id }}') === '1'; sessionStorage.removeItem('floor-eraser-{{ $floor->id }}'); } catch (e) {}
    let restored = null;
    try { restored = JSON.parse(sessionStorage.getItem('floor-view-{{ $floor->id }}') || 'null'); sessionStorage.removeItem('floor-view-{{ $floor->id }}'); } catch (e) {}
    if (restored && restored.w > 0) {
        state.view = restored;
    } else if (savedFrame) {
        const m = Math.max(savedFrame.w, savedFrame.h) * 0.08;
        state.view = { x: savedFrame.x - m, y: savedFrame.y - m, w: savedFrame.w + 2 * m, h: savedFrame.h + 2 * m };
    }
    applyView();
    if (eraserAgain) {
        setTool('eraser');
        render();
        setHint('Стёрто — вернулась трасса программы. Ластик включён. Выключить — Esc или «Ластик».');
    }
    if (pencilAgain) {
        setTool('pencil');
        render();
        setHint('Трасса сохранена (на плане — с пометкой ✎). Карандаш включён — рисуйте следующую группу. Выключить — Esc или «Править трассы».');
    }
})();
</script>
@endpush
