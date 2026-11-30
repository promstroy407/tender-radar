@extends('layouts.app')

@section('title', 'Настройки ЕИС')

@section('content')
    <h1>Настройки → ЕИС</h1>

    <form method="post" action="{{ route('settings.eis.update') }}" class="card" autocomplete="off">
        @csrf
        @method('put')
        <div>
            <h2>Токен ЕИС
                <span class="badge {{ $tokenSource ? 'on' : 'off' }}">
                    {{ match ($tokenSource) { 'settings' => 'задан здесь', 'env' => 'задан в .env на сервере', default => 'не задан' } }}
                </span>
            </h2>
            <p class="muted">Токен получателя данных с zakupki.gov.ru/pmd (вход через Госуслуги). Сохранённый токен не показывается.</p>
        </div>
        <label>
            Новый токен
            <input type="password" name="token" autocomplete="off" spellcheck="false">
        </label>
        @error('token')
            <p class="error">{{ $message }}</p>
        @enderror
        @if ($tokenSource === 'settings')
            <label class="check"><input type="checkbox" name="clear_token" value="1"> Удалить сохранённый токен</label>
        @endif
        <button type="submit">Сохранить</button>
    </form>

    <div class="card">
        <h2>Сбор контрактов</h2>
        <p class="muted">Каждое утро сервер забирает из реестра контрактов 44-ФЗ новые контракты по включённым регионам за последние 3 дня и оставляет наши: электромонтаж, слаботочку, пожарку и генподряд. Они появляются в «Тендерах». Ещё собираются новые закупки по увлажнению воздуха по всей России — «Тендеры → Увлажнение → Закупки».</p>
        <form method="post" action="{{ route('settings.eis.import') }}">
            @csrf
            <button type="submit" class="secondary">Загрузить за {{ $backfillDays }} дней</button>
        </form>
        @if ($importLog !== [])
            <table class="report">
                <thead><tr><th>День</th><th>Регион</th><th class="num">Файлов</th><th class="num">Наших</th></tr></thead>
                <tbody>
                    @foreach ($importLog as $row)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d.m') }}</td>
                            <td>{{ $regionNames[$row['region']] ?? $row['region'] }}@if ($row['source'] === \App\Enums\EisSource::Notices->value) <span class="muted">· закупки</span>@endif</td>
                            @if ($row['error'])
                                <td colspan="2" class="error">{{ $row['error'] }}</td>
                            @else
                                <td class="num">{{ $row['files'] }}</td>
                                <td class="num"><b>{{ $row['saved'] }}</b></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="muted">Сбор ещё не запускался.</p>
        @endif
    </div>

    <div class="card">
        <h2>Проверка доступа</h2>
        <p class="muted">Сервер запросит у ЕИС схему сервиса и реестр контрактов Марий Эл за последний рабочий день.</p>
        <form method="post" action="{{ route('settings.eis.probe') }}" style="display:flex;flex-direction:column;gap:8px">
            @csrf
            <details @if ($errors->hasAny(['region', 'subsystem', 'document_type', 'law', 'date'])) open @endif>
                <summary>Параметры проверки (для настройки сбора новых типов документов)</summary>
                <div class="row">
                    <label>Регион <input type="text" name="region" value="{{ old('region', '12') }}" maxlength="2" style="width:56px"></label>
                    <label>Закон <select name="law"><option value="44">44-ФЗ</option><option value="223" @selected(old('law') === '223')>223-ФЗ</option></select></label>
                    <label>Подсистема <input type="text" name="subsystem" value="{{ old('subsystem', 'RGK') }}" maxlength="12" style="width:90px"></label>
                    <label>Тип документа <input type="text" name="document_type" value="{{ old('document_type') }}" maxlength="60" placeholder="contract"></label>
                    <label>Дата <input type="date" name="date" value="{{ old('date') }}"></label>
                </div>
                @foreach (['region', 'subsystem', 'document_type', 'law', 'date'] as $field)
                    @error($field) <p class="error">{{ $message }}</p> @enderror
                @endforeach
            </details>
            <button type="submit" class="secondary">Проверить доступ к ЕИС</button>
        </form>

        @if ($report)
            <p class="muted">Последняя проверка: {{ $report['finished_at'] ?? '—' }}</p>
            @if ($report['ok'] ?? false)
                <div class="flash ok">Доступ есть. {{ $report['law'] ?? '44' }}-ФЗ, регион {{ $report['region'] ?? '—' }}, {{ $report['date'] ?? '' }}, подсистема {{ $report['subsystem'] ?? '—' }}, тип документа: {{ $report['document_type'] ?? '—' }}. Архивов: {{ $report['archives'] ?? 0 }}.</div>
            @else
                <div class="flash err">{{ $report['error'] ?? 'Ошибка' }}</div>
            @endif

            @foreach (($report['schema'] ?? []) as $type => $values)
                @if (str_contains(strtolower($type), 'subsystem') || str_contains(strtolower($type), 'documenttype'))
                    <details>
                        <summary>{{ $type }} ({{ count($values) }})</summary>
                        <p class="muted" style="word-break: break-word">{{ implode(', ', $values) }}</p>
                    </details>
                @endif
            @endforeach

            @if (! empty($report['sample']['files']))
                <details>
                    <summary>Файлы в архиве ({{ count($report['sample']['files']) }})</summary>
                    <p class="muted" style="word-break: break-word">{{ implode(', ', $report['sample']['files']) }}</p>
                </details>
            @endif
            @if (! empty($report['sample']['xml']))
                <details>
                    <summary>Образец XML: {{ $report['sample']['first_file'] }}</summary>
                    <pre style="white-space: pre-wrap; word-break: break-all; font-size: 12px; max-height: 480px; overflow: auto">{{ $report['sample']['xml'] }}</pre>
                </details>
            @endif
        @endif
    </div>
@endsection
