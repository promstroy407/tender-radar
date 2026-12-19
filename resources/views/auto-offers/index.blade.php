@extends('layouts.app')

@section('title', 'Проба автоотправки')

@section('top')
    <div>
        <h1>Проба автоотправки</h1>
        <p class="sub">Кому письмо ушло бы сейчас. Ничего не отправляется.</p>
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
    </section>

    @forelse ($contracts as $index => $contract)
        <article class="card tender">
            <div class="tags">
                @if ($index < $dailyLimit)
                    <span class="badge hot">УШЛО БЫ СЕГОДНЯ</span>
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
