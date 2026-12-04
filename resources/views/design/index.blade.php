@extends('layouts.app')

@section('title', 'Проекты')

@section('top')
    <div class="top-row">
        <div>
            <h1>Проекты</h1>
            <p class="sub">Загрузили план — расставили оборудование — посчитали работы и материалы</p>
        </div>
    </div>
@endsection

@section('content')
    <section class="card">
        <h3 class="section-title">Новый проект</h3>
        <form method="post" action="{{ route('design.store') }}" style="display:flex;flex-direction:column;gap:8px">
            @csrf
            <label>Название
                <input type="text" name="name" value="{{ old('name') }}" maxlength="255" required placeholder="Например: Дом Иванова, Семёновка">
            </label>
            @error('name') <p class="error">{{ $message }}</p> @enderror
            <label>Заказчик (необязательно)
                <input type="text" name="customer" value="{{ old('customer') }}" maxlength="255">
            </label>
            @error('customer') <p class="error">{{ $message }}</p> @enderror
            <label>Объект
                <select name="object_type" required>
                    @foreach ($objectTypes as $type)
                        <option value="{{ $type->value }}" @selected(old('object_type') === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
            </label>
            @error('object_type') <p class="error">{{ $message }}</p> @enderror
            <label>Вид работ
                <select name="mounting" required>
                    @foreach ($mountings as $mounting)
                        <option value="{{ $mounting->value }}" @selected(old('mounting') === $mounting->value)>{{ $mounting->label() }}</option>
                    @endforeach
                </select>
            </label>
            @error('mounting') <p class="error">{{ $message }}</p> @enderror
            <div class="grid2">
                <label>Плита
                    <select name="stove" required>
                        @foreach ($stoves as $stove)
                            <option value="{{ $stove->value }}" @selected(old('stove') === $stove->value)>{{ $stove->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Ввод
                    <select name="phases" required>
                        @foreach ($phases as $phase)
                            <option value="{{ $phase->value }}" @selected((string) old('phases') === (string) $phase->value)>{{ $phase->label() }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            @error('stove') <p class="error">{{ $message }}</p> @enderror
            @error('phases') <p class="error">{{ $message }}</p> @enderror
            <label>Разрешённая мощность по договору с сетями, кВт
                <input type="number" name="allowed_power_kw" value="{{ old('allowed_power_kw', '15') }}" min="1" max="150" step="0.1" required inputmode="decimal">
            </label>
            @error('allowed_power_kw') <p class="error">{{ $message }}</p> @enderror
            <label style="flex-direction:row;align-items:center;gap:8px">
                <input type="hidden" name="low_current" value="0">
                <input type="checkbox" name="low_current" value="1" @checked(old('low_current'))>
                Слаботочка (интернет, видеонаблюдение, домофон) — по желанию заказчика
            </label>
            <button type="submit">Создать и загрузить план</button>
        </form>
    </section>

    @forelse ($projects as $project)
        <article class="card">
            <h2 style="font-size:15px;font-weight:600;line-height:1.35">{{ $project->name }}</h2>
            <p class="muted">
                {{ $project->object_type->label() }} · {{ $project->phases->label() }} · этажей: {{ $project->floors_count }} · {{ $project->created_at->format('d.m.Y') }}
                @if ($project->customer) <br>{{ $project->customer }} @endif
            </p>
            <div class="between">
                <form method="post" action="{{ route('design.destroy', $project) }}" onsubmit="return confirm('Удалить проект, планы и расстановку?')">
                    @csrf
                    @method('delete')
                    <button type="submit" class="secondary small">Удалить</button>
                </form>
                <a class="button dark" href="{{ route('design.show', $project) }}">Открыть</a>
            </div>
        </article>
    @empty
        <div class="card empty">
            <p class="muted">Проектов пока нет. Создайте первый и загрузите план этажа — PDF или картинку.</p>
        </div>
    @endforelse
@endsection
