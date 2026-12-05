@extends('layouts.app')

@section('title', $project->name)

@section('top')
    <div class="top-row">
        <div>
            <h1>{{ $project->name }}</h1>
            <p class="sub">{{ $project->object_type->label() }} · {{ $project->stove->label() }} плита · {{ $project->phases->label() }} · {{ number_format($project->allowed_power_w / 1000, 1, ',', ' ') }} кВт</p>
        </div>
        <a class="button secondary small" href="{{ route('design') }}">Все проекты</a>
    </div>
@endsection

@section('content')
    <section class="card">
        <p class="muted">{{ $project->mounting->label() }}@if ($project->low_current) · слаботочка в расчёте @endif</p>
        @if ($project->customer) <p>Заказчик: {{ $project->customer }}</p> @endif
    </section>

    <section class="card">
        <h3 class="section-title">Как работать</h3>
        <p class="muted">1. Загрузите PDF проекта и под страницей с планом нажмите «Сделать этажом» — для каждого этажа. Размеры вписывать не нужно: масштаб берётся из чертежа (1:100). Плана нет — создайте этаж по размерам дома (внизу). 2. Если на листе несколько планов — в редакторе «Обрезать лишнее». 3. Расставьте щит, розетки, выключатели, светильники. 4. Расчёт, работы и материалы появятся ниже на этой странице.</p>
    </section>

    @foreach ($project->floors as $floor)
        <article class="card">
            <div class="between">
                <h2 style="font-size:15px;font-weight:600">{{ $floor->name }}</h2>
                <span class="muted">устройств: {{ $floor->devices->count() }}{{ $floor->hasDrawingScale() ? ' · чертёж 1:'.$floor->drawing_scale : ($floor->hasScale() ? ' · дом '.number_format((int) $floor->length_mm, 0, ',', ' ').' × '.number_format((int) $floor->width_mm, 0, ',', ' ').' мм' : ' · дом не обведён') }}</span>
            </div>
            <a href="{{ route('design.floors.edit', $floor) }}" aria-label="Открыть редактор: {{ $floor->name }}">
                @php
                    $view = $floor->frame_w !== null
                        ? [max(0, (int) $floor->frame_x - 40), max(0, (int) $floor->frame_y - 40), (int) $floor->frame_w + 80, (int) $floor->frame_h + 80]
                        : [0, 0, $floor->image_width, $floor->image_height];
                    $r = max($view[2], $view[3]) / 110;
                @endphp
                <svg viewBox="{{ implode(' ', $view) }}" style="width:100%;max-height:420px;border:1px solid var(--line);border-radius:10px;background:#fff;display:block" role="img" aria-label="План: {{ $floor->name }}, устройств {{ $floor->devices->count() }}">
                    <image href="{{ route('design.floors.image', $floor) }}?v={{ $floor->updated_at?->timestamp }}" x="0" y="0" width="{{ $floor->image_width }}" height="{{ $floor->image_height }}"/>
                    @foreach ($calculation->groups as $group)
                        @if (isset($group->routes[$floor->id]))
                            <polyline points="{{ $colors->polyline($group->routes[$floor->id]) }}" fill="none" stroke="{{ $colors->for($group->number) }}" stroke-width="{{ $r / 3 }}" stroke-opacity="0.85"><title>Группа {{ $group->number }}: {{ $group->title }}</title></polyline>
                        @endif
                    @endforeach
                    @foreach ($floor->devices as $device)
                        <circle cx="{{ $device->x }}" cy="{{ $device->y }}" r="{{ $r }}" fill="#1565c0" fill-opacity="0.85" stroke="#fff" stroke-width="{{ $r / 5 }}"><title>{{ $device->kind->label() }}</title></circle>
                    @endforeach
                </svg>
            </a>
            <div class="between">
                <form method="post" action="{{ route('design.floors.destroy', $floor) }}" onsubmit="return confirm('Удалить этаж и расстановку на нём?')">
                    @csrf
                    @method('delete')
                    <button type="submit" class="secondary small">Удалить этаж</button>
                </form>
                <a class="button dark" href="{{ route('design.floors.edit', $floor) }}">{{ $floor->hasScale() ? 'Расставить оборудование' : 'Обвести дом и расставить' }}</a>
            </div>
        </article>
    @endforeach

    <section class="card">
        <h3 class="section-title">Проект целиком (PDF)</h3>
        <p class="muted">Загрузите PDF один раз — ниже появятся все страницы. Нажмите «Сделать этажом» под страницей с планом.</p>
        <form method="post" action="{{ route('design.documents.store', $project) }}" enctype="multipart/form-data" class="row" style="align-items:center">
            @csrf
            <input type="file" name="document" accept=".pdf,application/pdf" required>
            <button type="submit">Загрузить PDF</button>
        </form>
        @error('document') <p class="error">{{ $message }}</p> @enderror
        @error('page') <p class="error">{{ $message }}</p> @enderror
    </section>

    @foreach ($project->documents as $document)
        <section class="card" id="doc-{{ $document->id }}">
            <div class="between">
                <h3 class="section-title">{{ $document->name }} · страниц: {{ $document->pages }}</h3>
                <form method="post" action="{{ route('design.documents.destroy', $document) }}" onsubmit="return confirm('Удалить файл? Этажи, сделанные из него, останутся.')">
                    @csrf
                    @method('delete')
                    <button type="submit" class="secondary small">Удалить файл</button>
                </form>
            </div>
            <details @if ($project->floors->isEmpty()) open @endif>
            <summary class="muted">Страницы файла — выбрать ещё этаж</summary>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px;margin-top:8px">
                @for ($page = 1; $page <= $document->pages; $page++)
                    <form method="post" action="{{ route('design.documents.floor', $document) }}" style="display:flex;flex-direction:column;gap:6px;border:1px solid var(--line);border-radius:10px;padding:6px">
                        @csrf
                        <input type="hidden" name="page" value="{{ $page }}">
                        <a href="{{ route('design.documents.page', [$document, $page]) }}" target="_blank" rel="noopener" title="Открыть крупнее">
                            <img src="{{ route('design.documents.page', [$document, $page]) }}" alt="Страница {{ $page }}" loading="lazy" style="width:100%;aspect-ratio:1.414;object-fit:contain;background:#fff;border-radius:6px">
                        </a>
                        <span class="muted">Страница {{ $page }}</span>
                        <input type="text" name="name" placeholder="Название этажа" value="{{ ($project->floors->count() + 1).' этаж' }}" maxlength="100" required>
                        <button type="submit" class="secondary small">Сделать этажом</button>
                    </form>
                @endfor
            </div>
            </details>
        </section>
    @endforeach

    <section class="card">
        <h3 class="section-title">Этаж без плана</h3>
        <p class="muted">Если чертежа нет — впишите размеры дома по наружным стенам: появится прямоугольник, в нём расставите оборудование.</p>
        <form method="post" action="{{ route('design.floors.blank', $project) }}" class="row" style="align-items:end;flex-wrap:wrap;gap:8px">
            @csrf
            <label>Название
                <input type="text" name="name" value="{{ old('name', ($project->floors->count() + 1).' этаж') }}" maxlength="100" required style="width:140px">
            </label>
            <label>Длина, мм
                <input type="number" name="length_mm" min="1000" max="100000" inputmode="numeric" value="{{ old('length_mm') }}" placeholder="10250" required style="width:110px">
            </label>
            <label>Ширина, мм
                <input type="number" name="width_mm" min="1000" max="100000" inputmode="numeric" value="{{ old('width_mm') }}" placeholder="7740" required style="width:110px">
            </label>
            <button type="submit" class="secondary">Создать этаж</button>
        </form>
        @error('length_mm') <p class="error">{{ $message }}</p> @enderror
        @error('width_mm') <p class="error">{{ $message }}</p> @enderror
        @error('name') <p class="error">{{ $message }}</p> @enderror
    </section>

    @php
        $num = fn (float $value, int $decimals = 1): string => number_format($value, $decimals, ',', ' ');
    @endphp
    <section class="card" id="raschet">
        <h3 class="section-title">Расчёт</h3>
        @error('calculation') <p class="error">{{ $message }}</p> @enderror
        @if ($calculation->hasProblems())
            @foreach ($calculation->problems as $problem)
                <p class="note-hot">{{ $problem }}</p>
            @endforeach
        @else
            <div class="kv">
                <span class="label">Расчётная мощность дома</span>
                <b>{{ $num($calculation->designKw) }} кВт · {{ $num($calculation->designCurrentA) }} А</b>
                <span class="muted">{{ $calculation->designNorm }}. Установленная по группам — {{ $num($calculation->installedKw, 2) }} кВт.</span>
            </div>
            @if ($calculation->designKw > $calculation->allowedKw)
                <p class="note-hot">Расчётная мощность {{ $num($calculation->designKw) }} кВт больше разрешённой по договору {{ $num($calculation->allowedKw) }} кВт — нужна заявка в сети на увеличение.</p>
            @endif
            <div class="kv">
                <span class="label">Ввод</span>
                <b>{{ $calculation->inputBreaker }} · {{ $calculation->inputCable }}</b>
                <span class="muted">Потеря напряжения на вводе {{ $num($calculation->inputDropPercent, 2) }} %. Щит на {{ $calculation->panelSize }} модулей (нужно {{ $calculation->panelModules }} с запасом 20 %).</span>
            </div>
            @if ($calculation->phaseLoadsKw !== [])
                <div class="kv">
                    <span class="label">Нагрузка по фазам</span>
                    <b>@foreach ($calculation->phaseLoadsKw as $phase => $kw){{ $phase }} — {{ $num($kw, 2) }} кВт@if (! $loop->last) · @endif @endforeach</b>
                </div>
            @endif

            <div style="overflow-x:auto">
                <table class="report">
                    <thead>
                        <tr><th>Гр.</th><th>Что питает</th><th class="num">кВт</th><th class="num">А</th><th>Аппарат</th><th>Кабель</th><th class="num">м</th><th class="num">ΔU, %</th>@if ($calculation->phaseLoadsKw !== [])<th>Фаза</th>@endif</tr>
                    </thead>
                    <tbody>
                        @foreach ($calculation->groups as $group)
                            <tr @if (! $group->ok()) style="background:var(--errbg)" @endif>
                                <td><span style="color:{{ $colors->for($group->number) }}" aria-hidden="true">■</span> {{ $group->number }}</td>
                                <td>
                                    {{ $group->title }}@if ($group->auto) <span class="muted">· авто</span>@endif
                                    <div class="muted">@foreach ($group->devices as $label => $n){{ $label }} — {{ $n }}@if (! $loop->last), @endif @endforeach</div>
                                    @foreach ($group->warnings as $warning)
                                        <p class="error">{{ $warning }}</p>
                                    @endforeach
                                </td>
                                <td class="num">{{ $num($group->powerKw, 2) }}</td>
                                <td class="num">{{ $num($group->currentA) }}</td>
                                <td>{{ $group->breaker }}</td>
                                <td>{{ $group->cable }}</td>
                                <td class="num">{{ $num($group->lengthM) }}</td>
                                <td class="num">{{ $num($group->totalDropPercent, 2) }}</td>
                                @if ($calculation->phaseLoadsKw !== [])<td>{{ $group->phase }}</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="muted">ΔU — потеря напряжения от ввода до конца группы; допустимо: свет 3 %, прочее 4 % (СП 256.1325800.2016, п. 8.23).</p>

            <h3 class="section-title">Объёмы работ</h3>
            <table class="report">
                <thead><tr><th>Работа</th><th>Ед.</th><th class="num">Кол-во</th></tr></thead>
                <tbody>
                    @foreach ($calculation->works as $work)
                        <tr><td>{{ $work->name }}@if ($work->note !== '') <span class="muted">· {{ $work->note }}</span>@endif</td><td>{{ $work->unit }}</td><td class="num">{{ $num($work->quantity(), 0) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            <div class="between">
                @if ($project->estimate)
                    <a href="{{ route('calculator.show', $project->estimate) }}">Открыть последний расчёт цены</a>
                @else
                    <span class="muted">Цены подставит калькулятор по вашему прайсу.</span>
                @endif
                <a class="button secondary" href="{{ route('design.sheets', $project) }}">Скачать проект PDF</a>
                <form method="post" action="{{ route('design.estimate', $project) }}">
                    @csrf
                    <button type="submit">Передать в калькулятор</button>
                </form>
            </div>

            @if ($materials !== null && $materials->rows !== [])
                <h3 class="section-title" id="materialy">Материалы</h3>
                <div style="overflow-x:auto">
                    <table class="report">
                        <thead><tr><th>Материал</th><th>Ед.</th><th class="num">Кол-во</th><th class="num">Цена</th><th class="num">Сумма</th></tr></thead>
                        <tbody>
                            @foreach ($materials->rows as $row)
                                <tr @if ($row->price === null) style="background:var(--errbg)" @endif>
                                    <td>
                                        {{ $row->material->name }}
                                        <div class="muted">
                                            @if ($row->price === null)
                                                <a href="{{ route('materials') }}#material-{{ $row->material->id }}">нет цены — вписать ссылку на товар →</a>
                                            @else
                                                {{ $row->price->source }}@if ($row->price->offer?->priced_at), {{ $row->price->offer->priced_at->format('d.m.Y') }}@endif
                                                @if ($row->price->stale) · <span style="color:var(--hot)">давно не обновлялась</span>@endif
                                            @endif
                                        </div>
                                    </td>
                                    <td>{{ $row->line->unit }}</td>
                                    <td class="num">{{ $num($row->line->quantity(), 0) }}</td>
                                    <td class="num">{{ $row->price === null ? '—' : $money->format($row->price->unitKopecks) }}</td>
                                    <td class="num">{{ $row->sumKopecks === null ? '—' : $money->format($row->sumKopecks) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr><th colspan="4">Итого материалы{{ $materials->unpriced > 0 ? ' (без '.$materials->unpriced.' поз. без цены)' : '' }}</th><th class="num">{{ $money->format($materials->totalKopecks) }}</th></tr>
                        </tfoot>
                    </table>
                </div>
                <p class="muted">По фактической цене магазина, без наценки; светильники не входят — их выбирает заказчик. Цена — первый магазин по порядку: Леман ПРО, ВсеИнструменты, ЭТМ; если ни в одном нет — своя цена. <a href="{{ route('materials') }}">Справочник материалов</a></p>
            @endif

            <details>
                <summary class="muted">Допущения расчёта</summary>
                @foreach ($calculation->assumptions as $assumption)
                    <p class="muted">{{ $assumption }}</p>
                @endforeach
            </details>
        @endif
    </section>

    @if ($counts !== [])
        <section class="card">
            <h3 class="section-title">Что расставлено</h3>
            @foreach ($counts as $label => $count)
                <div class="between"><span>{{ $label }}</span><b>{{ $count }} шт.</b></div>
            @endforeach
        </section>
    @endif
@endsection
