@extends('layouts.app')

@section('title', 'Карточка тендера')

@section('top')
    <div class="top-row" style="justify-content:flex-start;gap:4px">
        <a class="back" href="{{ $backUrl }}" aria-label="Назад к списку">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1 style="font-size:17px;font-weight:600">Карточка тендера</h1>
    </div>
@endsection

@php
    $company = $contract->company;
    $offer = $contract->offer;
    $deal = $contract->deal;
@endphp

@section('main_class', 'with-actions')

@section('content')
    <section class="card">
        <div class="tags">
            @if ($contract->isHot())
                <span class="badge hot">ГОРЯЧИЙ · СУБПОДРЯД СМП</span>
            @endif
            <span class="badge">{{ $contract->law->label() }}</span>
            <span class="badge">{{ $contract->region->name }}</span>
            <span class="badge">{{ $contract->kind->label() }}</span>
        </div>
        <h2 style="font-size:17px;line-height:1.35">{{ $contract->subject }}</h2>
        <div class="grid2">
            <div class="kv"><span class="label">Цена контракта</span><b style="font-size:16px;font-weight:700">{{ $money->format($contract->amount_kopecks) }}</b></div>
            <div class="kv"><span class="label">Срок работ</span><b>{{ $contract->ends_at ? 'до '.$contract->ends_at->translatedFormat('j F Y') : 'не указан' }}</b></div>
            <div class="kv"><span class="label">Заказчик</span><span>{{ $contract->customer_name }}</span></div>
            <div class="kv"><span class="label">Контракт подписан</span><span>{{ $contract->signed_at->translatedFormat('j F Y') }}</span></div>
        </div>
        @if ($contract->requires_smp_subcontract)
            <div class="note-hot">Заказчик обязал победителя привлечь субподрядчиков из МСП (ч. 5 ст. 30 44-ФЗ): генподрядчику нужно кого-то нанять.</div>
        @endif
        @if ($contract->sections->isNotEmpty())
            <div style="display:flex;flex-direction:column;gap:6px">
                <span class="label">Найдено в документации</span>
                <div class="tags">
                    @foreach ($contract->sections as $section)
                        <span class="tag">{{ $section->label() }}</span>
                    @endforeach
                </div>
            </div>
        @endif
        <a href="{{ $eisUrl }}" target="_blank" rel="noopener" style="font-size:13px;font-weight:500;min-height:32px;display:inline-flex;align-items:center">Открыть контракт в ЕИС →</a>
    </section>

    <section class="card">
        <h3 class="section-title" style="text-transform:uppercase;letter-spacing:.5px">Победитель</h3>
        <div class="kv">
            <b style="font-size:16px">{{ $company->name }}</b>
            <span class="muted">ИНН {{ $company->inn }}@if ($company->city) · {{ $company->city }}@endif</span>
        </div>
        <div class="contacts" style="display:flex;flex-direction:column;gap:8px">
            <div><span>Почта</span><span>{{ $company->email ?? 'нет' }}</span></div>
            <div><span>Телефон</span><span>@if ($company->phone)<a href="tel:{{ $company->phone }}">{{ $company->phone }}</a>@else нет @endif</span></div>
            <div><span>Сайт</span><span>{{ $company->website ?? 'нет' }}</span></div>
            <div><span>Руководитель</span><span>{{ $company->director_name ?? 'нет' }}</span></div>
            @if ($company->contacts_checked_at)
                @if ($company->vk_url)<div><span>ВК</span><span><a href="{{ $company->vk_url }}" target="_blank" rel="noopener">{{ $company->vk_url }}</a></span></div>@endif
                @if ($company->telegram_url)<div><span>Telegram</span><span><a href="{{ $company->telegram_url }}" target="_blank" rel="noopener">{{ $company->telegram_url }}</a></span></div>@endif
                @if ($company->whatsapp_phone)<div><span>WhatsApp</span><span><a href="https://wa.me/{{ $company->whatsapp_phone }}" target="_blank" rel="noopener">+{{ $company->whatsapp_phone }}</a></span></div>@endif
                @if ($company->site_phone)<div><span>Телефон с сайта</span><span><a href="tel:{{ $company->site_phone }}">{{ $company->site_phone }}</a></span></div>@endif
                @if ($company->form_url)<div><span>Форма заявки</span><span><a href="{{ $company->form_url }}" target="_blank" rel="noopener">на сайте</a></span></div>@endif
            @endif
        </div>
        <p class="muted" style="font-size:12px">Источник контактов: карточка контракта в ЕИС@if ($company->contacts_checked_at); ВК, мессенджеры и форма — с сайта {{ $company->site_url }}, проверено {{ $company->contacts_checked_at->format('d.m.Y') }}@if ($company->contacts_error) ({{ $company->contacts_error }})@endif @endif.</p>
    </section>

    <section class="card">
        <div class="between">
            <h3 class="section-title" style="text-transform:uppercase;letter-spacing:.5px">Наш просчёт</h3>
            @if ($estimateSummary && $estimateSummary->hasData())
                <a href="{{ route('estimates.show', $contract) }}" style="font-size:13px;font-weight:600">Подробно →</a>
            @endif
        </div>
        @if ($estimateSummary && $estimateSummary->hasData())
            <div class="grid2">
                <div class="kv"><span class="label">Работы</span><b style="font-size:18px">{{ $money->format($estimateSummary->workKopecks()) }}</b></div>
                <div class="kv"><span class="label">От суммы контракта</span><b>{{ $estimateSummary->shareLabel() ?? '—' }}</b></div>
            </div>
            <p class="muted" style="font-size:12px">{{ $estimateSummary->fromCustomerEstimate() ? 'По смете заказчика, без материалов и оборудования.' : 'По проекту и ведомостям, по нормам ГЭСН региона, без материалов.' }}</p>
            @foreach (array_slice($estimateSummary->sections, 0, 4) as $row)
                <div class="between" style="font-size:14px"><span>{{ $row['section']->label() }}</span><span>{{ $money->format($row['kopecks']) }}</span></div>
            @endforeach
            @if ($estimateSummary->fromCustomerEstimate())
                <a href="{{ route('estimates.materials', $contract) }}" style="font-size:13px;font-weight:600">Лоток и комплектующие по смете →</a>
            @endif
        @elseif ($contract->estimate)
            <p class="muted">Документация читается — просчёт появится через пару минут. Если не появится — в документации нет читаемой сметы, ведомости или проекта (сканы — следующий этап).</p>
            <a href="{{ route('estimates.show', $contract) }}" style="font-size:13px;font-weight:600">Что прочиталось →</a>
        @elseif ($documents['useful'] !== [])
            <p class="muted">Просчёт ещё не запускался.</p>
            <form method="post" action="{{ route('tenders.documents.estimate', $contract) }}">
                @csrf
                <button type="submit">Посчитать</button>
            </form>
        @else
            <p class="muted">Считать пока не из чего: в документации закупки нет сметы, ведомости работ или проекта.</p>
        @endif
    </section>

    <section class="card">
        <div class="between">
            <h3 class="section-title" style="text-transform:uppercase;letter-spacing:.5px">Документация</h3>
            @if ($contract->notification_number)
                <a href="https://zakupki.gov.ru/epz/order/extendedsearch/results.html?searchString={{ $contract->notification_number }}" target="_blank" rel="noopener" style="font-size:13px;font-weight:600">В ЕИС →</a>
            @endif
        </div>
        @if ($documents['useful'] !== [])
            <ul class="docs">
                @foreach ($documents['useful'] as $document)
                    <li>
                        <span class="badge" style="margin-right:6px">{{ $kindLabels[$document->id] ?? '' }}</span>
                        <a href="{{ $document->url }}" target="_blank" rel="noopener">{{ $document->name }}</a>
                        @if ($document->size_bytes)<span class="muted"> · {{ number_format($document->size_bytes / 1048576, 1, ',', ' ') }} МБ</span>@endif
                    </li>
                @endforeach
            </ul>
        @elseif ($contract->documents_checked_at)
            <p class="muted">Сметы, ведомости работ и проекта в извещении нет.</p>
        @elseif ($contract->notification_number)
            <p class="muted">Документация ещё не загружена из ЕИС.</p>
        @else
            <p class="muted">У контракта нет номера извещения — документацию найти нельзя.</p>
        @endif
        @if ($documents['other'] !== [])
            <details>
                <summary class="muted" style="font-size:13px">Прочие файлы закупки ({{ count($documents['other']) }})</summary>
                <ul class="docs" style="margin-top:8px">
                    @foreach ($documents['other'] as $document)
                        <li class="muted" style="font-size:13px"><a href="{{ $document->url }}" target="_blank" rel="noopener">{{ $document->name }}</a></li>
                    @endforeach
                </ul>
            </details>
        @endif
        @if ($contract->notification_number)
            <form method="post" action="{{ route('tenders.documents.fetch', $contract) }}">
                @csrf
                <button type="submit" class="secondary small">{{ $contract->documents_checked_at ? 'Обновить из ЕИС' : 'Найти документацию' }}</button>
            </form>
        @endif
    </section>

    <details class="card">
        <summary>Текст письма для этого победителя</summary>
        <p class="letter">{{ $message }}</p>
    </details>
@endsection

@section('bottom')
    <div class="actionbar">
        <div>
            @if ($offer && $deal)
                <a role="status" class="flash ok" href="{{ route('deals.show', $deal) }}" style="display:block;text-align:center;font-weight:600">
                    КП отправлено ({{ $offer->channel->label() }}, {{ $offer->sent_at->translatedFormat('j F') }}). Сделка: «{{ $deal->status->label() }}» →
                </a>
            @else
                <form method="post" action="{{ route('offers.email', $contract) }}">
                    @csrf
                    <button type="submit" style="width:100%;min-height:48px" @disabled(! $mailReady || ! $company->email)>Отправить КП на почту</button>
                </form>
                @if (! $mailReady)
                    <p class="muted" style="text-align:center;font-size:12px">Почта kp@es12.ru ещё не подключена — пока через мессенджер.</p>
                @endif
            @endif
            <div class="grid3">
                <form method="post" action="{{ route('offers.messenger', $contract) }}" target="_blank" data-after-open>
                    @csrf
                    <input type="hidden" name="channel" value="whatsapp">
                    <button type="submit" class="secondary" style="width:100%;font-size:13px" @disabled(! $whatsappUrl)>WhatsApp</button>
                </form>
                <form method="post" action="{{ route('offers.messenger', $contract) }}" target="_blank" data-after-open data-copy="{{ $message }}">
                    @csrf
                    <input type="hidden" name="channel" value="telegram">
                    <button type="submit" class="secondary" style="width:100%;font-size:13px" @disabled(! $telegramUrl)>Telegram</button>
                </form>
                <form method="post" action="{{ route('offers.dismiss', $contract) }}">
                    @csrf
                    <button type="submit" class="secondary" style="width:100%;font-size:13px;color:var(--muted)" @disabled($deal !== null)>Не интересно</button>
                </form>
            </div>
            @if (! $company->phone)
                <p class="muted" style="text-align:center;font-size:12px">Нет мобильного номера — мессенджеры недоступны.</p>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
    // Мессенджер открывается в новой вкладке; для Telegram текст письма копируется,
    // его остаётся вставить в чат. Эта страница обновляется, чтобы показать статус.
    document.querySelectorAll('form[data-after-open]').forEach((form) => {
        form.addEventListener('submit', () => {
            const text = form.dataset.copy;
            if (text && navigator.clipboard) {
                navigator.clipboard.writeText(text).catch(() => {});
            }
            setTimeout(() => location.reload(), 1500);
        });
    });
</script>
@endpush
