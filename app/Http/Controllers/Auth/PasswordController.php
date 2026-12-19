<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasswordChangeRequest;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;

/**
 * Смена пароля из «Настроек». Текущий пароль не спрашиваем: владелец его не записал
 * (19.12.2026), а войти сюда можно только уже вошедшим. Другие входы после смены закрываются.
 */
class PasswordController extends Controller
{
    public function __construct(
        private readonly AuthFactory $auth,
    ) {}

    public function update(PasswordChangeRequest $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        $user->password = $request->password();
        $user->save();

        $guard = $this->auth->guard();
        if ($guard instanceof StatefulGuard) {
            $guard->logoutOtherDevices($request->password());
        }
        $request->session()->regenerate();

        return redirect()->route('settings')->with('status', 'Пароль сменён. Вход: '.$user->email.' и новый пароль.');
    }
}
