@extends('layouts.app')

@section('title', 'Закупки — увлажнение')
@section('top_toggle', 'Фильтры')

@section('top')
    <div class="top-row">
        <div>
            <h1>Увлажнение воздуха</h1>
            <p class="sub">Новые закупки по всей России: поставка, монтаж, обслуживание</p>
        </div>
        <a class="button icon-button" href="{{ request()->fullUrl() }}" aria-label="Обновить список">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
        </a>
    </div>
    @php
        $scope = array_filter(['hum' => $humidificationType?->value, 'region' => $region]);
        $statusQuery = $status === \App\Enums\NoticeStatus::Open ? [] : ['status' => $status->value];
    @endphp
    <nav class="chips" aria-label="Победители или закупки">
        <a class="chip" href="{{ route('home', ['filter' => 'humidification']) }}">Победители</a>
        <a class="chip active" href="{{ route('purchases') }}" aria-current="page">Закупки</a>
    </nav>
    <nav class="chips toggles" aria-label="Приём заявок">
        @foreach ($statuses as $item)
            <a class="chip {{ $item === $status ? 'active' : '' }}"
               href="{{ route('purchases', ($item === \App\Enums\NoticeStatus::Open ? [] : ['status' => $item->value]) + $scope) }}"
               @if ($item === $status) aria-current="page" @endif>
                {{ $item->label() }} <span class="n">{{ $counts[$item->value] }}</span>
            </a>
        @endforeach
    </nav>
    <nav class="chips toggles" aria-label="Что закупают">
        <a class="chip {{ $humidificationType === null ? 'active' : '' }}" href="{{ route('purchases', $statusQuery + array_filter(['region' => $region])) }}">Всё</a>
        @foreach ($humidificationTypes as $type)
            <a class="chip {{ $humidificationType === $type ? 'active' : '' }}" href="{{ route('purchases', $statusQuery + ['hum' => $type->value] + array_filter(['region' => $region])) }}">{{ $type->label() }}</a>
        @endforeach
    </nav>
    @if ($regions->isNotEmpty())
        <form method="get" action="{{ route('purchases') }}" class="row" style="flex-wrap:nowrap">
            @foreach ($statusQuery + array_filter(['hum' => $humidificationType?->value]) as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <label style="flex:1;min-width:0">Регион
                <select name="region" onchange="this.form.submit()">
                    <option value="">все регионы</option>
                    @foreach ($regions as $item)
                        <option value="{{ $item->code }}" @selected($region === $item->code)>{{ $item->name }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><button type="submit" class="small">Показать</button></noscript>
        </form>
    @endif
@endsection

@section('content')
    @forelse ($notices as $notice)
        @php $open = $notice->isOpen($now); @endphp
        <article class="card tender {{ $open ? '' : 'viewed' }}">
            <div class="tags">
                <span class="badge hot">УВЛАЖНЕНИЕ · {{ mb_strtoupper($notice->humidificationType()->label()) }}</span>
                <span class="badge">{{ $notice->law->label() }}</span>
                <span class="badge">{{ $notice->region->name }}</span>
                @if ($notice->placing_way)
                    <span class="badge">{{ $notice->placing_way }}</span>
                @endif
            </div>
            <h2>{{ $notice->subject }}</h2>
            <div class="between">
                <span class="sum">{{ $notice->max_price_kopecks !== null ? $money->format($notice->max_price_kopecks) : 'НМЦК не указана' }}</span>
                @if ($notice->submission_ends_at)
                    <span class="muted" @if ($open) style="color:var(--hot);font-weight:600" @endif>
                        {{ $open ? 'заявки до' : 'приём закрыт' }} {{ $notice->submission_ends_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
                    </span>
                @endif
            </div>
            <p class="muted" style="color:var(--ink2)">Заказчик: <b>{{ $notice->customer_name }}</b>@if ($notice->customer_inn), ИНН {{ $notice->customer_inn }}@endif</p>
            @if ($notice->contact_person || $notice->contact_phone || $notice->contact_email)
                <p class="muted" style="font-size:13px">
                    {{ $notice->contact_person }}
                    @if ($notice->contact_phone) · <a href="tel:{{ preg_replace('/[^\d+]/', '', $notice->contact_phone) }}">{{ $notice->contact_phone }}</a>@endif
                    @if ($notice->contact_email) · <a href="mailto:{{ $notice->contact_email }}">{{ $notice->contact_email }}</a>@endif
                </p>
            @endif
            @if ($notice->delivery_place)
                <p class="muted" style="font-size:12px">Место: {{ $notice->delivery_place }}</p>
            @endif
            @if ($notice->contract)
                <p class="muted" style="color:var(--ink2)">Контракт заключён, победитель: <b>{{ $notice->contract->company->name }}</b></p>
            @endif
            <p class="muted" style="font-size:12px">№ {{ $notice->purchase_number }} · опубликована {{ $notice->published_at->timezone(config('app.timezone'))->format('d.m.Y') }} · загружена {{ $notice->created_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</p>
            <div class="row" style="justify-content:flex-end">
                @if ($notice->contract)
                    <a class="button secondary" href="{{ route('tenders.show', $notice->contract) }}">Карточка победителя</a>
                @endif
                <a class="button dark" href="{{ $eisLinks->noticeUrl($notice->purchase_number) }}" target="_blank" rel="noopener">Открыть в ЕИС</a>
            </div>
        </article>
    @empty
        <div class="card empty">
            <h2>{{ $status === \App\Enums\NoticeStatus::Open ? 'Открытых закупок нет' : 'Завершённых закупок за 30 дней нет' }}</h2>
            <p class="muted">Закупки по увлажнению собираются из ЕИС каждое утро по всем регионам России.</p>
        </div>
    @endforelse

    @if ($notices->hasMorePages())
        <div class="pager">
            <a class="button secondary" href="{{ $notices->nextPageUrl() }}">Показать ещё</a>
        </div>
    @endif
@endsection
