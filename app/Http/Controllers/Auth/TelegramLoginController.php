<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\TelegramLoginService;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Вход по одноразовой ссылке из Telegram-бота — без пароля. */
class TelegramLoginController extends Controller
{
    public function __construct(
        private readonly TelegramLoginService $login,
        private readonly RateLimiter $limiter,
        private readonly AuthFactory $auth,
    ) {}

    public function send(Request $request): RedirectResponse
    {
        // Не чаще раза в минуту: иначе кнопкой можно засыпать владельца сообщениями.
        $key = 'telegram-login-send';
        if ($this->limiter->tooManyAttempts($key, 1)) {
            return redirect()->route('login')->with('status', 'Ссылка уже отправлена — посмотрите Telegram. Новую можно через минуту.');
        }
        if (! $this->login->send()) {
            return redirect()->route('login')->with('error', 'Telegram владельца не привязан к Тендер-Радару — войдите по почте и паролю.');
        }
        $this->limiter->hit($key, 60);

        return redirect()->route('login')->with('status', 'Ссылка для входа отправлена в Telegram (придёт в течение минуты). Откройте её на этом устройстве.');
    }

    /**
     * Страница с кнопкой «Войти». Ссылку тратит только нажатие (POST): Telegram сам
     * открывает ссылки ради превью, и одноразовая ссылка сгорала до нажатия владельцем.
     */
    public function show(string $token): View
    {
        return view('auth.telegram-login', ['token' => $token]);
    }

    public function enter(Request $request, string $token): RedirectResponse
    {
        $user = $this->login->consume($token);
        if ($user === null) {
            return redirect()->route('login')->with('error', 'Ссылка устарела или уже использована. Запросите новую.');
        }

        $guard = $this->auth->guard();
        if ($guard instanceof StatefulGuard) {
            $guard->login($user, remember: true);
        }
        $request->session()->regenerate();

        return redirect()->route('home');
    }
}
