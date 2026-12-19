@extends('layouts.app')

@section('title', 'Автоотправка писем')

@section('top')
    <div>
        <h1>Автоотправка писем</h1>
        <p class="sub">{{ $enabled ? 'Включена: по будням в 9:37 письма уходят по этому списку.' : 'Выключена: ничего не отправляется, это проба.' }}</p>
    </div>
@endsection

@section('content')
    <section class="card">
        <p class="muted">
            Отбор: профильные и генподряд с нашими разделами, рабочие регионы и сумма от порога региона,
            подписан за последние {{ $freshDays }} дней, у победителя есть почта, по контракту нет сделки и письма,
            этому победителю не писали {{ $pauseDays }} дней, в документации есть проект или смета с нашими работами (не меньше 5 позиций, наших работ от 400 000 ₽, но не дороже контракта). Сначала крупные. В день — не больше {{ $dailyLimit }}.
        </p>
        <p><b>Прошли отбор: {{ $contracts->count() }}</b></p>
        @can('update', \App\Models\Setting::class)
            @if ($enabled)
                <form method="post" action="{{ route('auto-offers.disable') }}">
                    @csrf
                    @method('delete')
                    <button type="submit" class="secondary">Выключить автоотправку</button>
                </form>
            @elseif ($mailReady)
                <form method="post" action="{{ route('auto-offers.enable') }}">
                    @csrf
                    <button type="submit">Включить автоотправку</button>
                </form>
            @else
                <p class="muted">Чтобы включить, подключите почту: <a href="{{ route('settings.mail') }}">«Настройки → Почта»</a>.</p>
            @endif
        @endcan
    </section>

    @forelse ($contracts as $index => $contract)
        <article class="card tender">
            <div class="tags">
                @if ($index < $dailyLimit)
                    <span class="badge hot">{{ $enabled ? 'УЙДЁТ В БЛИЖАЙШУЮ ОТПРАВКУ' : 'УШЛО БЫ СЕГОДНЯ' }}</span>
                @endif
                <span class="badge">{{ $contract->kind->label() }}</span>
                <span class="badge">{{ $contract->region->name }}</span>
                <span class="badge">{{ $contract->sections->map->shortLabel()->implode(' · ') }}</span>
            </div>
            <h2>{{ $contract->subject }}</h2>
            <div class="between">
                <span class="sum">{{ $money->format($contract->amount_kopecks) }}</span>
                <span class="muted">заключён {{ $contract->signed_at->format('d.m.Y') }}</span>
            </div>
            <p class="muted" style="color:var(--ink2)">Победитель: <b>{{ $contract->company->name }}</b> · {{ $contract->company->email }}</p>
            @php $summary = $summaries[$contract->id]; @endphp
            @if ($summary !== null)
                <p class="muted" style="color:var(--ink2)">Наш просчёт работ: <b>{{ $money->format($summary->priceListKopecks) }}</b> · посчитано позиций {{ $summary->linesPriced }} из {{ $summary->linesTotal }}</p>
            @endif
            <p class="muted" style="font-size:13px">Тема письма: {{ $subjects[$contract->id] }}</p>
            <div class="row" style="justify-content:flex-end">
                @if ($summary !== null)
                    <a class="button secondary" href="{{ route('estimates.show', $contract) }}">Просчёт</a>
                @endif
                <a class="button secondary" href="{{ route('tenders.show', $contract) }}">Карточка</a>
            </div>
        </article>
    @empty
        <div class="card empty">
            <h2>Сейчас никто не проходит отбор</h2>
        </div>
    @endforelse
@endsection
