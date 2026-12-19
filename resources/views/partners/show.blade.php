@extends('layouts.app')

@section('title', 'Партнёр')

@section('top')
    <div class="top-row" style="justify-content:flex-start;gap:4px">
        <a class="back" href="{{ route('partners', ['status' => $partner->status->value]) }}" aria-label="Назад к партнёрам">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1 style="font-size:17px;font-weight:600">Партнёр</h1>
    </div>
@endsection

@section('content')
    <section class="card">
        <div class="tags">
            <span class="badge">{{ $partner->status->label() }}</span>
            <span class="badge">{{ $partner->kind->label() }}</span>
        </div>
        <h2 style="font-size:17px;line-height:1.35">{{ $partner->name }}</h2>
        <div class="contacts" style="display:flex;flex-direction:column;gap:8px">
            <div><span>Город</span><span>{{ collect([$partner->city, $partner->region])->filter()->implode(', ') ?: 'нет' }}</span></div>
            <div><span>Телефон</span><span>@if ($partner->phone)<a href="tel:{{ $partner->firstLink($partner->phone) }}">{{ $partner->phone }}</a>@else нет @endif</span></div>
            <div><span>Почта</span><span>@if ($partner->email)<a href="mailto:{{ $partner->firstLink($partner->email) }}">{{ $partner->email }}</a>@else нет @endif</span></div>
            @if ($partner->vk)<div><span>ВК</span><span><a href="{{ $partner->firstLink($partner->vk) }}" target="_blank" rel="noopener">{{ $partner->firstLink($partner->vk) }}</a></span></div>@endif
            @if ($partner->site)<div><span>Сайт</span><span><a href="{{ $partner->firstLink($partner->site) }}" target="_blank" rel="noopener">{{ $partner->firstLink($partner->site) }}</a></span></div>@endif
            @if ($partner->telegram)<div><span>Telegram</span><span><a href="{{ $partner->firstLink($partner->telegram) }}" target="_blank" rel="noopener">{{ $partner->firstLink($partner->telegram) }}</a></span></div>@endif
            @if ($partner->contacted_at)<div><span>Писали</span><span>{{ $partner->contacted_at->translatedFormat('j F Y') }}</span></div>@endif
            @if ($partner->source_url)<div><span>2ГИС</span><span><a href="{{ $partner->source_url }}" target="_blank" rel="noopener">карточка</a></span></div>@endif
        </div>
    </section>

    <section class="card">
        <h3 class="section-title">Написать</h3>
        <p class="muted">Сначала вопрос — можно ли прислать подробности. Предложение — только тем, кто ответил «да».</p>
        @if ($whatsappQuestion)
            <a class="button secondary" href="{{ $whatsappQuestion }}" target="_blank" rel="noopener">WhatsApp: вопрос</a>
        @endif
        @if ($whatsappOffer && in_array($partner->status, [\App\Enums\PartnerStatus::Agreed, \App\Enums\PartnerStatus::OfferSent, \App\Enums\PartnerStatus::Negotiation], true))
            <a class="button secondary" href="{{ $whatsappOffer }}" target="_blank" rel="noopener">WhatsApp: предложение</a>
        @endif
        <details>
            <summary>Тексты</summary>
            <p style="white-space:pre-line;font-size:14px"><b>Вопрос:</b> {{ $question }}</p>
            <p style="white-space:pre-line;font-size:14px"><b>Предложение:</b> {{ $offer }}</p>
        </details>
    </section>

    <section class="card">
        <h3 class="section-title">Этап</h3>
        <form method="post" action="{{ route('partners.status', $partner) }}" class="status-grid">
            @csrf
            @method('put')
            @foreach ($statuses as $option)
                <button type="submit" name="status" value="{{ $option->value }}" class="secondary" aria-pressed="{{ $option === $partner->status ? 'true' : 'false' }}">{{ $option->label() }}</button>
            @endforeach
        </form>
        @error('status') <p class="error">{{ $message }}</p> @enderror
    </section>

    <form method="post" action="{{ route('partners.update', $partner) }}" class="card">
        @csrf
        @method('put')
        <label>Напомнить
            <input type="date" name="remind_on" value="{{ old('remind_on', $partner->remind_on?->toDateString()) }}">
        </label>
        @error('remind_on') <p class="error">{{ $message }}</p> @enderror
        <label>Переписка и заметки
            <textarea name="note" rows="5" maxlength="5000" placeholder="Что ответили, о чём договорились">{{ old('note', $partner->note) }}</textarea>
        </label>
        @error('note') <p class="error">{{ $message }}</p> @enderror
        <button type="submit">Сохранить</button>
    </form>
@endsection
