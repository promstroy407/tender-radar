@extends('layouts.app')

@section('title', 'Настройки почты')

@section('content')
    <h1>Настройки → Почта</h1>

    <form method="post" action="{{ route('settings.mail.update') }}" class="card" autocomplete="off">
        @csrf
        @method('put')

        <div>
            <h2>Ящик для писем победителям
                <span class="badge {{ $passwordSet ? 'on' : 'off' }}">{{ $passwordSet ? 'подключён' : 'не подключён' }}</span>
            </h2>
            <p class="muted">Письма уходят с этого ящика от имени «Александр Шатунов».</p>
        </div>
        <label>
            Ящик
            <input type="email" name="address" value="{{ old('address', $address) }}" required maxlength="255" spellcheck="false">
        </label>
        @error('address')
            <p class="error">{{ $message }}</p>
        @enderror

        <div>
            <h2>Пароль приложения</h2>
            <p class="muted">Не пароль от почты, а отдельный пароль для программ: Яндекс ID → «Безопасность» → «Пароли приложений» → «Почта». Сохранённый пароль здесь не показывается; чтобы заменить — вставьте новый.</p>
        </div>
        <label>
            Новый пароль приложения
            <input type="password" name="password" autocomplete="new-password" spellcheck="false">
        </label>
        @error('password')
            <p class="error">{{ $message }}</p>
        @enderror
        @if ($passwordSet)
            <label class="check"><input type="checkbox" name="clear_password" value="1"> Удалить сохранённый пароль</label>
        @endif

        <button type="submit">Сохранить</button>
    </form>

    @if ($passwordSet)
        <form method="post" action="{{ route('settings.mail.test') }}" class="card">
            @csrf
            <p class="muted">Отправить проверочное письмо на {{ $address }}.</p>
            <button type="submit">Проверить</button>
        </form>
    @endif
@endsection
