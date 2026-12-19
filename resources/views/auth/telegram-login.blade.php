@extends('layouts.app')

@section('title', 'Вход')

@section('top')
    <h1>Тендер-Радар</h1>
    <p class="sub">Вход по ссылке из Telegram</p>
@endsection

@section('main_class', 'narrow-bottom')

@section('content')
    <form method="post" action="{{ route('login.telegram.enter', ['token' => $token]) }}" class="card">
        @csrf
        <p class="muted">Нажмите, чтобы войти на этом устройстве. Ссылка сработает один раз.</p>
        <button type="submit">Войти</button>
    </form>
@endsection
