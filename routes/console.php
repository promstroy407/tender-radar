<?php

declare(strict_types=1);

use App\Jobs\RefreshMaterialPrices;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Запасной режим Telegram (TELEGRAM_UPDATES_MODE=polling); в режиме webhook команда сразу выходит.
// Опрос длится до 35 секунд. Метка «уже идёт» живёт 2 минуты, а не сутки: если опрос
// оборвался (перезапуск при выкладке), бот не замолкает до завтра.
Schedule::command('telegram:poll')->everyMinute()->withoutOverlapping(2);

// Новые сообщения владельцу из «почтового ящика» (ветка soobshcheniya) — в очередь.
Schedule::command('owner-messages:import')->everyMinute()->withoutOverlapping(5);

// Сообщения и напоминания владельцу, чей срок наступил, и повторы неудачных (до 3 попыток).
Schedule::command('owner-messages:send')->everyMinute()->withoutOverlapping(5);

// Нормативы ГЭСН и ставки труда (ФГИС ЦС публикует их поквартально): раз в неделю, ночью.
Schedule::command('normatives:sync --if-stale=7')->dailyAt('03:17')->withoutOverlapping();

// Контракты старше 30 дней без сделки, КП и просчёта — из ленты (решение 28.11.2026).
Schedule::command('contracts:prune-stale')->dailyAt('05:23')->withoutOverlapping();

// Закупки по увлажнению: через 30 дней после срока подачи заявок — из списка (решение 30.11.2026).
Schedule::command('notices:prune-stale')->dailyAt('05:27')->withoutOverlapping();

// Сбор контрактов и извещений о закупках из ЕИС за последние 3 дня: ЕИС публикует
// с задержкой, повтор не дублирует.
Schedule::command('eis:import --days=3')->dailyAt('05:41')->withoutOverlapping(30);

// Цены материалов раздела «Проект» с сайтов магазинов: раз в неделю, ночью в понедельник.
Schedule::job(new RefreshMaterialPrices)->weeklyOn(1, '04:13');

// Контакты победителей из отбора на их сайтах (ВК, мессенджеры, форма) — до утренней отправки.
Schedule::command('companies:find-contacts')->dailyAt('08:47')->withoutOverlapping(60);

// Автоотправка первого письма победителям (если владелец включил): по будням утром,
// не больше дневного лимита. Итог — владельцу в Telegram (решение 19.12.2026).
Schedule::command('offers:auto-send')->weekdays()->at('09:37')->withoutOverlapping(60);
