<?php

declare(strict_types=1);

use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\OwnerMessageController;
use App\Http\Controllers\Api\PriceGapController;
use App\Http\Middleware\AuthenticateApiToken;
use Illuminate\Support\Facades\Route;

// Заявки с сайта es12.ru. Сначала ограничение частоты (30 в минуту), потом токен.
Route::post('leads', [LeadController::class, 'store'])
    ->middleware(['throttle:leads', AuthenticateApiToken::class.':services.leads.token'])
    ->name('api.leads.store');

// Чему в прайсе нет цены — для ежедневного поиска рыночных цен. Только названия работ.
Route::get('price-gaps', [PriceGapController::class, 'index'])
    ->middleware('throttle:price-gaps')
    ->name('api.price-gaps');

// Сообщения и напоминания владельцу в Telegram — их ставит Claude по просьбе владельца.
Route::middleware(['throttle:owner-messages', AuthenticateApiToken::class.':services.owner_messages.token'])
    ->prefix('owner-messages')->name('api.owner-messages.')
    ->controller(OwnerMessageController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('{ownerMessage}', 'destroy')->name('destroy');
    });
