@extends('layouts.app')

@section('title', 'Партнёры')

@section('top')
    <div class="between">
        <div>
            <h1>Партнёры</h1>
            <p class="sub">Увлажнение: дизайнеры, строители, климат</p>
        </div>
        <a class="button secondary" href="{{ route('deals') }}" style="min-height:40px;font-size:13px">Сделки</a>
    </div>
    <nav class="scroll-x" aria-label="Этапы">
        @foreach ($statuses as $item)
            <a class="stat {{ $item === $status ? 'active' : '' }}" href="{{ route('partners', array_filter(['status' => $item->value, 'kind' => $kind?->value, 'region' => $region])) }}"
               @if ($item === $status) aria-current="page" @endif>
                <b>{{ $counts[$item->value] }}</b><span>{{ $item->label() }}</span>
            </a>
        @endforeach
    </nav>
    <nav class="chips" aria-label="Кто">
        <a class="chip {{ $kind === null ? 'active' : '' }}" href="{{ route('partners', array_filter(['status' => $status->value, 'region' => $region])) }}">Все</a>
        @foreach ($kinds as $item)
            <a class="chip {{ $item === $kind ? 'active' : '' }}" href="{{ route('partners', array_filter(['status' => $status->value, 'kind' => $item->value, 'region' => $region])) }}">{{ $item->label() }}</a>
        @endforeach
    </nav>
    @if (count($regions) > 1)
        <nav class="chips" aria-label="Регион">
            <a class="chip {{ $region === null ? 'active' : '' }}" href="{{ route('partners', array_filter(['status' => $status->value, 'kind' => $kind?->value])) }}">Все регионы</a>
            @foreach ($regions as $item)
                <a class="chip {{ $item === $region ? 'active' : '' }}" href="{{ route('partners', array_filter(['status' => $status->value, 'kind' => $kind?->value, 'region' => $item])) }}">{{ $item }}</a>
            @endforeach
        </nav>
    @endif
@endsection

@section('content')
    @forelse ($items as $partner)
        <a class="card" href="{{ route('partners.show', $partner) }}" style="color:var(--ink)">
            <div class="between">
                <span style="font-size:15px;font-weight:600">{{ $partner->name }}</span>
                <span class="badge" style="flex:none">{{ $partner->kind->label() }}</span>
            </div>
            <p class="muted" style="color:var(--ink2)">{{ collect([$partner->city, $partner->channel])->filter()->implode(' · ') }}</p>
            @if ($partner->remind_on || $partner->contacted_at)
                <div class="between muted" style="font-size:12px">
                    <span>@if ($partner->contacted_at) Писали {{ $partner->contacted_at->translatedFormat('j F') }} @endif</span>
                    <span style="font-weight:600;color:var(--ink2)">@if ($partner->remind_on) Напомнить {{ $partner->remind_on->translatedFormat('j F') }} @endif</span>
                </div>
            @endif
        </a>
    @empty
        <div class="card empty">
            <h2>Здесь пока пусто</h2>
            <p class="muted">Загрузите базу партнёров файлом CSV — ниже.</p>
        </div>
    @endforelse

    @can('create', \App\Models\Partner::class)
        <form method="post" action="{{ route('partners.import') }}" enctype="multipart/form-data" class="card">
            @csrf
            <h3 class="section-title">Загрузить базу</h3>
            <p class="muted">Файл CSV из таблицы «Партнёры по увлажнению». Фирмы, которые уже есть, обновятся, дублей не будет.</p>
            <input type="file" name="file" accept=".csv,text/csv" required>
            @error('file') <p class="error">{{ $message }}</p> @enderror
            <button type="submit" class="secondary">Загрузить</button>
        </form>
    @endcan
@endsection
