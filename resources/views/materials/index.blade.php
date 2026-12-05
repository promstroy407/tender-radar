@extends('layouts.app')

@section('title', 'Материалы')

@section('top')
    <div class="top-row" style="justify-content:flex-start;gap:4px">
        <a class="back" href="{{ route('settings') }}" aria-label="Назад к настройкам">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <div>
            <h1 style="font-size:17px;font-weight:600">Материалы</h1>
            <p class="sub" style="font-size:12px">Цены для ведомости материалов в разделе «Проект»</p>
        </div>
    </div>
@endsection

@section('content')
    <div class="card">
        <p class="muted">Материалы появляются здесь сами, когда расчёт проекта их потребует. Для каждого вставьте ссылку на карточку товара в магазине и сколько единиц в упаковке (бухта кабеля 100 м — «100»). Цены сервер берёт с сайтов сам раз в неделю, ночью в понедельник. Считается первый магазин по порядку, где цена есть: Леман ПРО, ВсеИнструменты, ЭТМ. Если ни в одном — своя цена.</p>
        <form method="post" action="{{ route('materials.refresh') }}">
            @csrf
            <button type="submit" class="secondary">Обновить цены сейчас</button>
        </form>
    </div>

    @if ($errors->any())
        <div class="flash err" role="alert">{{ $errors->first() }}</div>
    @endif

    @forelse ($materials as $material)
        @php($price = $prices[$material->id] ?? null)
        <details class="card" id="material-{{ $material->id }}" style="gap:6px" @if ($price === null) open @endif>
            <summary style="justify-content:space-between;gap:8px">
                <span style="font-size:14px">{{ $material->name }}</span>
                <span style="flex:none;font-size:13px;{{ $price === null ? 'color:var(--hot)' : '' }}">
                    {{ $price === null ? 'нет цены' : $money->format($price->unitKopecks).'/'.$material->unit.' · '.$price->source }}
                </span>
            </summary>
            @foreach ($material->offers->sortBy(fn ($offer) => array_search($offer->store, $stores, true)) as $offer)
                <div style="font-size:13px">
                    <div class="between">
                        <a href="{{ $offer->url }}" target="_blank" rel="noopener nofollow">{{ $offer->store->label() }}</a>
                        <b>{{ $offer->unitPriceKopecks() === null ? '—' : $money->format($offer->unitPriceKopecks()).'/'.$material->unit }}</b>
                    </div>
                    <span class="muted" style="font-size:12px">
                        @if ($offer->price_kopecks !== null) упаковка {{ $money->format($offer->price_kopecks) }}, взято {{ $offer->priced_at?->format('d.m.Y H:i') }}. @endif
                        @if ($offer->error) <span style="color:var(--hot)">{{ $offer->checked_at?->format('d.m.Y H:i') }}: {{ $offer->error }}</span> @endif
                        @if ($offer->checked_at === null) Ещё не проверялась. @endif
                    </span>
                </div>
            @endforeach
            <form method="post" action="{{ route('materials.update', $material) }}" style="display:flex;flex-direction:column;gap:10px">
                @csrf
                @method('put')
                <label>Название
                    <input name="name" value="{{ $material->name }}" maxlength="255" required>
                </label>
                <div style="display:flex;gap:8px">
                    <label style="flex:1">Ед.
                        <select name="unit">
                            @foreach ($units as $unit)
                                <option value="{{ $unit }}" @selected($material->unit === $unit)>{{ $unit }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label style="flex:2">Своя цена за {{ $material->unit }}, ₽
                        <input name="manual_price_rubles" inputmode="decimal" value="{{ $money->input($material->manual_price_kopecks) }}" placeholder="если в магазинах нет">
                    </label>
                </div>
                @foreach ($stores as $store)
                    @php($offer = $material->offers->first(fn ($o) => $o->store === $store))
                    <div style="display:flex;gap:8px;align-items:flex-end">
                        <label style="flex:3">{{ $store->label() }} — ссылка на товар
                            <input name="offers[{{ $store->value }}][url]" type="url" maxlength="500" value="{{ $offer?->url }}" placeholder="https://{{ $store->host() }}/…">
                        </label>
                        <label style="flex:1">В упаковке, {{ $material->unit }}
                            <input name="offers[{{ $store->value }}][pack]" inputmode="decimal" value="{{ $offer ? rtrim(rtrim(number_format($offer->pack_milli / 1000, 3, ',', ''), '0'), ',') : '' }}" placeholder="1">
                        </label>
                    </div>
                @endforeach
                <button type="submit">Сохранить</button>
            </form>
        </details>
    @empty
        <div class="card"><p class="muted">Пока пусто. Откройте проект с расставленным щитом — нужные материалы появятся здесь сами.</p></div>
    @endforelse
@endsection
