@extends('layouts.app')

@section('title', $floor->name.' — '.$floor->project->name)
@section('main_class', 'wide')

@section('top')
    <div class="top-row">
        <div>
            <h1>{{ $floor->name }}</h1>
            <p class="sub">{{ $floor->project->name }}</p>
        </div>
        <a class="button secondary small" href="{{ route('design.show', $floor->project) }}">К проекту</a>
    </div>
@endsection

@section('content')
    <style>
        main.wide { max-width:1400px; }
        .editor { display:grid; grid-template-columns:220px minmax(0,1fr); gap:10px; align-items:start; }
        .palette { display:flex; flex-direction:column; gap:6px; position:sticky; top:8px; }
        .palette button { justify-content:flex-start; gap:8px; min-height:36px; font-size:13px; padding:0 10px; }
        .palette button[aria-pressed="true"] { outline:3px solid var(--ink); }
        .palette .mark { display:inline-flex; min-width:30px; justify-content:center; border-radius:6px; background:#fff; color:var(--ink); font-size:11px; padding:2px 4px; }
        .canvas { overflow:auto; border:1px solid var(--line); border-radius:12px; background:#fff; max-height:78vh; touch-action:none; }
        .canvas svg { display:block; cursor:crosshair; }
        .hint { font-size:13px; }
        #scale-form[hidden] { display:none !important; }
        @media (max-width:800px) { .editor { grid-template-columns:1fr; } .palette { position:static; flex-direction:row; flex-wrap:wrap; } }
    </style>

    <section class="card">
        <p class="hint" id="hint" role="status"></p>
        <form id="scale-form" hidden style="display:flex;gap:6px;align-items:end;flex-wrap:wrap">
            <label style="font-size:13px">Длина отрезка, мм
                <input type="number" id="scale-mm" min="100" max="200000" step="1" inputmode="numeric" placeholder="например, 6000" style="width:160px">
            </label>
            <button type="submit" class="small">Применить масштаб</button>
            <button type="button" class="secondary small" id="scale-cancel">Отмена</button>
        </form>
        <div class="between" style="flex-wrap:wrap">
            <span class="muted" id="scale-info"></span>
            <span style="display:flex;gap:6px;align-items:center">
                <button type="button" class="secondary small" id="zoom-out" aria-label="Уменьшить">−</button>
                <button type="button" class="secondary small" id="zoom-in" aria-label="Увеличить">+</button>
                <button type="button" id="save">Сохранить</button>
            </span>
        </div>
    </section>

    <div class="editor">
        <div class="palette" role="toolbar" aria-label="Инструменты">
            <button type="button" class="secondary" data-tool="scale"><span class="mark">↔</span>Масштаб</button>
            <button type="button" class="secondary" data-tool="select"><span class="mark">✥</span>Двигать / удалить</button>
            @foreach ($kinds as $kind)
                <button type="button" class="secondary" data-tool="{{ $kind->value }}"><span class="mark">{{ $kind->mark() }}</span>{{ $kind->label() }}</button>
            @endforeach
            <label style="font-size:13px">Группа для новых
                <input type="number" id="group" min="1" max="99" placeholder="авто" inputmode="numeric">
            </label>
            <button type="button" class="secondary small" id="delete" disabled>Удалить выбранное</button>
        </div>
        <div class="canvas" id="canvas">
            <svg id="plan" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {{ $floor->image_width }} {{ $floor->image_height }}" width="{{ $floor->image_width }}" height="{{ $floor->image_height }}">
                <image href="{{ route('design.floors.image', $floor) }}" x="0" y="0" width="{{ $floor->image_width }}" height="{{ $floor->image_height }}"/>
                <g id="scale-layer"></g>
                <g id="device-layer"></g>
            </svg>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const kinds = @json(collect($kinds)->mapWithKeys(fn ($k) => [$k->value => ['mark' => $k->mark(), 'label' => $k->label()]]));
    const state = {
        devices: @json($devices),
        scalePx: @json($floor->scale_px),
        scaleMm: @json($floor->scale_mm),
        tool: null, selected: null, zoom: 1, dirty: false, scaleStart: null,
    };
    const W = {{ $floor->image_width }}, H = {{ $floor->image_height }};
    // Значок — около 14 экранных пикселей при любом увеличении.
    let R = 14;
    const svg = document.getElementById('plan');
    const layer = document.getElementById('device-layer');
    const scaleLayer = document.getElementById('scale-layer');
    const hint = document.getElementById('hint');
    const NS = 'http://www.w3.org/2000/svg';
    const colors = ['#b8860b','#1565c0','#6a1b9a','#2e7d32','#c62828','#ef6c00','#00838f','#283593','#558b2f','#ad1457','#00695c','#4527a0','#9e2a52'];

    const point = (e) => {
        const p = svg.createSVGPoint(); p.x = e.clientX; p.y = e.clientY;
        const m = p.matrixTransform(svg.getScreenCTM().inverse());
        return { x: Math.min(W, Math.max(0, Math.round(m.x))), y: Math.min(H, Math.max(0, Math.round(m.y))) };
    };
    const setHint = () => {
        if (!scaleForm.hidden) return;
        const t = state.tool;
        hint.textContent = !state.scalePx
            ? 'Шаг 1. Выберите «Масштаб», щёлкните по двум концам стены известной длины и введите её длину в мм.'
            : t === 'scale' ? 'Щёлкните по двум концам стены известной длины.'
            : t === 'select' ? 'Перетащите устройство мышкой. Щелчок — выбрать, клавиша Delete — удалить.'
            : t ? 'Щёлкайте по плану, где стоит «' + kinds[t].label + '».'
            : 'Выберите слева, что ставить. Не забудьте «Сохранить».';
        const info = document.getElementById('scale-info');
        info.textContent = state.scalePx
            ? 'Масштаб: ' + state.scaleMm + ' мм = ' + state.scalePx + ' пикс. · устройств: ' + state.devices.length + (state.dirty ? ' · есть несохранённое' : '')
            : 'Масштаб не задан · устройств: ' + state.devices.length;
    };
    const render = () => {
        layer.replaceChildren();
        state.devices.forEach((d, i) => {
            const g = document.createElementNS(NS, 'g');
            g.dataset.index = i;
            const c = document.createElementNS(NS, 'circle');
            c.setAttribute('cx', d.x); c.setAttribute('cy', d.y); c.setAttribute('r', R);
            c.setAttribute('fill', d.group ? colors[(d.group - 1) % colors.length] : '#455a64');
            c.setAttribute('fill-opacity', '0.85');
            c.setAttribute('stroke', i === state.selected ? '#000' : '#fff');
            c.setAttribute('stroke-width', i === state.selected ? R / 3 : R / 6);
            const t = document.createElementNS(NS, 'text');
            t.setAttribute('x', d.x); t.setAttribute('y', d.y + R * 0.35);
            t.setAttribute('text-anchor', 'middle'); t.setAttribute('font-size', R * 0.9);
            t.setAttribute('font-family', 'sans-serif'); t.setAttribute('fill', '#fff'); t.setAttribute('pointer-events', 'none');
            t.textContent = (kinds[d.kind]?.mark || '?') + (d.group ? d.group : '');
            const title = document.createElementNS(NS, 'title');
            title.textContent = (kinds[d.kind]?.label || d.kind) + (d.group ? ', группа ' + d.group : '');
            g.append(c, t, title);
            layer.append(g);
        });
        document.getElementById('delete').disabled = state.selected === null;
        setHint();
    };
    const drawScale = (a, b) => {
        scaleLayer.replaceChildren();
        if (!a) return;
        const l = document.createElementNS(NS, 'line');
        l.setAttribute('x1', a.x); l.setAttribute('y1', a.y);
        l.setAttribute('x2', (b || a).x); l.setAttribute('y2', (b || a).y);
        l.setAttribute('stroke', '#d32f2f'); l.setAttribute('stroke-width', R / 3);
        scaleLayer.append(l);
    };
    const changed = () => { state.dirty = true; render(); };

    document.querySelectorAll('[data-tool]').forEach((b) => b.addEventListener('click', () => {
        state.tool = state.tool === b.dataset.tool ? null : b.dataset.tool;
        state.scaleStart = null; drawScale(null);
        document.querySelectorAll('[data-tool]').forEach((x) => x.setAttribute('aria-pressed', String(x.dataset.tool === state.tool)));
        setHint();
    }));

    let drag = null;
    svg.addEventListener('pointerdown', (e) => {
        const p = point(e);
        const g = e.target.closest('g[data-index]');
        if (state.tool === 'select' || (!state.tool && g)) {
            state.selected = g ? Number(g.dataset.index) : null;
            if (g) { drag = { index: state.selected }; svg.setPointerCapture(e.pointerId); }
            render();
            return;
        }
        if (state.tool === 'scale') {
            if (!state.scaleStart) { state.scaleStart = p; drawScale(p); return; }
            const a = state.scaleStart; drawScale(a, p); state.scaleStart = null;
            const px = Math.round(Math.hypot(p.x - a.x, p.y - a.y));
            if (px < 10) { hint.textContent = 'Слишком короткий отрезок — щёлкните по концам длинной стены.'; return; }
            state.pendingScalePx = px;
            scaleForm.hidden = false;
            document.getElementById('scale-mm').focus();
            return;
        }
        if (state.tool && kinds[state.tool]) {
            const group = parseInt(document.getElementById('group').value, 10);
            state.devices.push({ kind: state.tool, x: p.x, y: p.y, group: group >= 1 && group <= 99 ? group : null });
            state.selected = state.devices.length - 1;
            changed();
        }
    });
    svg.addEventListener('pointermove', (e) => {
        if (!drag) return;
        const p = point(e);
        Object.assign(state.devices[drag.index], p);
        state.dirty = true; render();
    });
    svg.addEventListener('pointerup', () => { drag = null; });

    const scaleForm = document.getElementById('scale-form');
    scaleForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const mm = parseInt(document.getElementById('scale-mm').value, 10);
        if (!(mm >= 100 && mm <= 200000)) { hint.textContent = 'Введите длину от 100 до 200 000 мм.'; return; }
        state.scalePx = state.pendingScalePx; state.scaleMm = mm;
        scaleForm.hidden = true; drawScale(null); changed();
    });
    document.getElementById('scale-cancel').addEventListener('click', () => { scaleForm.hidden = true; drawScale(null); setHint(); });

    const removeSelected = () => {
        if (state.selected === null) return;
        state.devices.splice(state.selected, 1); state.selected = null; changed();
    };
    document.getElementById('delete').addEventListener('click', removeSelected);
    document.addEventListener('keydown', (e) => {
        if ((e.key === 'Delete' || e.key === 'Backspace') && e.target === document.body) { e.preventDefault(); removeSelected(); }
    });
    document.getElementById('group').addEventListener('change', (e) => {
        if (state.selected === null) return;
        const g = parseInt(e.target.value, 10);
        state.devices[state.selected].group = g >= 1 && g <= 99 ? g : null; changed();
    });

    const applyZoom = () => {
        svg.setAttribute('width', Math.round(W * state.zoom)); svg.setAttribute('height', Math.round(H * state.zoom));
        R = 14 / state.zoom; render();
    };
    document.getElementById('zoom-in').addEventListener('click', () => { state.zoom = Math.min(4, state.zoom * 1.25); applyZoom(); });
    document.getElementById('zoom-out').addEventListener('click', () => { state.zoom = Math.max(0.1, state.zoom / 1.25); applyZoom(); });
    // Сначала план целиком по ширине окна.
    const box = document.getElementById('canvas');
    state.zoom = Math.min(1, (box.clientWidth - 2) / W, (window.innerHeight * 0.78 - 2) / H) || 1;
    applyZoom();

    const save = async () => {
        const button = document.getElementById('save');
        button.disabled = true;
        try {
            const response = await fetch(@json(route('design.floors.layout', $floor)), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                body: JSON.stringify({ scale_px: state.scalePx, scale_mm: state.scaleMm, devices: state.devices }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                const first = data.errors ? Object.values(data.errors)[0][0] : 'Не сохранилось, попробуйте ещё раз.';
                hint.textContent = first;
                return;
            }
            state.dirty = false; setHint();
            hint.textContent = 'Сохранено: ' + data.saved + ' устройств.';
        } catch (err) {
            hint.textContent = 'Нет связи с сервером — расстановка не сохранена, попробуйте ещё раз.';
        } finally {
            button.disabled = false;
        }
    };
    document.getElementById('save').addEventListener('click', save);
    window.addEventListener('beforeunload', (e) => { if (state.dirty) { e.preventDefault(); e.returnValue = ''; } });

    render();
})();
</script>
@endpush
