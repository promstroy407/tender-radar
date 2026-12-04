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

    @foreach ($project->floors as $floor)
        <article class="card">
            <div class="between">
                <h2 style="font-size:15px;font-weight:600">{{ $floor->name }}</h2>
                <span class="muted">устройств: {{ $floor->devices->count() }}{{ $floor->hasScale() ? '' : ' · масштаб не задан' }}</span>
            </div>
            <a href="{{ route('design.floors.edit', $floor) }}">
                <img src="{{ route('design.floors.image', $floor) }}" alt="План: {{ $floor->name }}" style="width:100%;border:1px solid var(--line);border-radius:10px;background:#fff" loading="lazy">
            </a>
            <div class="between">
                <form method="post" action="{{ route('design.floors.destroy', $floor) }}" onsubmit="return confirm('Удалить этаж и расстановку на нём?')">
                    @csrf
                    @method('delete')
                    <button type="submit" class="secondary small">Удалить этаж</button>
                </form>
                <a class="button dark" href="{{ route('design.floors.edit', $floor) }}">Расставить оборудование</a>
            </div>
        </article>
    @endforeach

    <section class="card">
        <h3 class="section-title">{{ $project->floors->isEmpty() ? 'План первого этажа' : 'Добавить этаж' }}</h3>
        <form method="post" action="{{ route('design.floors.store', $project) }}" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:8px">
            @csrf
            <label>Название этажа
                <input type="text" name="name" value="{{ old('name', $project->floors->isEmpty() ? '1 этаж' : ($project->floors->count() + 1).' этаж') }}" maxlength="100" required>
            </label>
            @error('name') <p class="error">{{ $message }}</p> @enderror
            <label>План — PDF (берётся первая страница) или картинка
                <input type="file" name="plan" accept=".pdf,.png,.jpg,.jpeg,.webp,application/pdf,image/*" required>
            </label>
            @error('plan') <p class="error">{{ $message }}</p> @enderror
            <button type="submit">Загрузить план</button>
        </form>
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
