# Сервер Тендер-Радара

- Сервер: FirstVDS, Москва, `promstroy4071.fvds.ru`, 45.10.218.63, Ubuntu 24.04.
- Адрес приложения: https://tender.es12.ru (A-запись `tender` в зоне es12.ru, DNSmanager FirstVDS).
- Каталог: `/opt/tender-radar`, пользователь `deploy`. Секреты — только в `/opt/tender-radar/.env`.
- Вход: веб-консоль FirstVDS (root). SSH по паролю и root по SSH закрыты.
- В веб-консоли не работает вставка из буфера, а при наборе через автоматизацию не проходят
  символы с Shift (`_ @ : | & "`). Обход: `printf '\072'` → «:», `printf '\100'` → «@»
  внутри обратных кавычек. Секреты в консоль не вводим — для этого страница настроек.
- Администратор приложения: `docker compose exec app php artisan app:create-admin <почта> <имя>`.

## Выкладка

CI на зелёном коммите в `main` переносит его в ветку `production`.
Таймер `tender-radar-deploy.timer` раз в 2 минуты забирает `production` и запускает `scripts/server/deploy.sh`.

```
systemctl list-timers tender-radar-deploy.timer
journalctl -u tender-radar-deploy.service -n 50
```

## Бэкапы

- Ежедневно в 3:30 `scripts/server/backup.sh` (cron от `deploy`) кладёт базу в
  `/opt/backups/db-ГГГГ-ММ-ДД.sql.gz`, хранятся 14 дней. На сервере, поставленном
  до 02.12.2026, в `/etc/cron.d/tender-radar-backup` старая строка с тем же
  `pg_dump` — работает так же; заменить можно повторным `setup.sh`.
- Каждую ночь в 04:15 программа резерва ([promstroy407/rezerv](https://github.com/promstroy407/rezerv),
  `/opt/rezerv`) через `scripts/server/rezerv-dump.sh` отправляет на Яндекс Диск
  владельца, в `Приложения/Резерв/tender-radar/`, базу, `.env` и шаблон КП — зашифрованными
  (документацию и сметы тендеров не копируем: приложение скачает их заново, решение 02.12.2026)
  единым паролем владельца. Оттуда копия скачивается на его компьютер.
  Установка (один раз, root, веб-консоль): `git clone https://github.com/promstroy407/rezerv /opt/rezerv`
  и `/opt/rezerv/install.sh`. Журнал: `journalctl -u rezerv -n 100`.
- Восстановление на новом сервере — `Резерв/КАК РАЗВЕРНУТЬ.txt` на Диске.
  `.env` берётся из копии: секреты страницы настроек зашифрованы его `APP_KEY`.

## Заявки с сайта es12.ru

Сайт отправляет заявки на `POST https://tender.es12.ru/api/leads` с заголовком
`Authorization: Bearer <LEADS_API_TOKEN>`. Каждая заявка — сделка «Сайт / Новая».
Ответы: 201 — создана, 200 — такой `external_id` уже был, 401 — нет или неверный токен,
422 — ошибки полей, 429 — больше 30 запросов в минуту.

Токен создаётся на сервере командой (в веб-консоли, без символов с Shift):

```
bash /opt/tender-radar/scripts/server/leads-token.sh
```

Скрипт пишет `LEADS_API_TOKEN` в `.env`, обновляет кэш настроек и присылает токен
владельцу ботом (из веб-консоли текст не скопировать). Если чат владельца не привязан —
показывает в консоли. Владелец копирует токен в `.env` сайта и удаляет сообщение.
Новый токен — тот же скрипт с `--force`, затем обновить его на сайте и выполнить
`docker compose up -d`, чтобы контейнеры перечитали `.env`.

## Сообщения и напоминания владельцу от Claude

Claude по просьбе владельца ставит ему сообщение, файл (до 45 МБ) или напоминание на
`https://tender.es12.ru/api/owner-messages` с заголовком `Authorization: Bearer <OWNER_MESSAGES_TOKEN>`.
Отправляет бот этого сервера через пересыльщик: компьютер владельца не нужен.

- `POST` (multipart): `text` (до 4000 знаков) и (или) `file`, `file_name`, `send_at`
  (ISO 8601; пусто — сразу, не дальше 2 лет). 201 — принято, 401 — токен, 422 — поля.
- `GET` — очередь неотправленных; `DELETE /api/owner-messages/{id}` — отменить (409 — уже ушло).
- Срок наступил — сообщение уходит в течение минуты (`owner-messages:send` по расписанию);
  «сразу» — через очередь `notify`. Сбой — до 3 попыток, причина в `last_error` и журнале.
- Вложение лежит в `storage/app/private/owner-messages` до отправки, потом удаляется;
  неотправленные попадают в резерв (`dump-lib.sh`).

Токен создаётся в веб-консоли сервера (без символов с Shift):

```
bash /opt/tender-radar/scripts/server/owner-messages-token.sh
```

Скрипт пишет токен в `.env`, присылает его владельцу ботом и перезапускает контейнеры.
Владелец добавляет его в Claude как **сетевой секрет** среды (claude.ai/code → среда →
Edit cloud environment → Network secrets → Add secret: сайт `tender.es12.ru`, заголовок
`Authorization`, префикс `Bearer`) и удаляет сообщение. Посредник Claude сам подставляет
токен в запросы к этому сайту: Claude значения не видит, адрес открывается без списка
разрешённых сайтов.

### Почтовый ящик в ветке `soobshcheniya` (для Claude из любого чата)

Сетевой секрет Claude работает не во всех чатах, поэтому есть второй путь — через GitHub.
Claude запускает `scripts/claude/to-owner.sh "текст" [--at время] [--file путь]`:
в ветку `soobshcheniya` ложится `inbox/<id>.json` и вложение. `pull-deploy.sh` при каждой
проверке обновлений (раз в 2 минуты) распаковывает ветку в `/opt/tender-radar/.owner-inbox`,
`owner-messages:import` раз в минуту заносит новое в ту же очередь, бот отправляет.
Из ящика берутся только тексты и файлы — ничего не выполняется. Файлы старше 2 суток не
разбираются; непринятое (ошибка в полях) остаётся записью с причиной в `last_error`.

## Telegram через пересыльщик

С московских серверов FirstVDS `api.telegram.org` недоступен. Все запросы к Bot API идут
через пересыльщик `https://tg.udallenka.ru/<секретный-путь>` (у Тендер-Радара свой путь,
отдельный от сайта es12.ru). Адрес собирается так: `{TELEGRAM_API_URL}/bot{TOKEN}/{метод}`.
Через пересыльщик ходит только Telegram; zakupki.gov.ru и остальное — напрямую.

Переменные в `.env` (значения в репозиторий не пишутся, в ошибках и журналах заменяются на `***`):

| Переменная | Что это |
|---|---|
| `TELEGRAM_BOT_TOKEN` | токен бота от @BotFather |
| `TELEGRAM_API_URL` | `https://tg.udallenka.ru/<секретный-путь>`; пусто — `https://api.telegram.org` |
| `TELEGRAM_WEBHOOK_SECRET` | создаётся командой `php artisan telegram:webhook-secret` (значение не выводится) |
| `TELEGRAM_UPDATES_MODE` | `webhook` (по умолчанию) или `polling` |

После правки `.env`: `docker compose run --rm --no-deps app php artisan optimize`.

Проверка:

```
cd /opt/tender-radar
docker compose run --rm --no-deps app php artisan telegram:webhook me     # бот отвечает через пересыльщик
docker compose run --rm --no-deps app php artisan telegram:webhook set    # Telegram будет слать на /telegram/webhook
docker compose run --rm --no-deps app php artisan telegram:webhook info   # смотреть «последняя ошибка»
```

Webhook идёт напрямую от Telegram на https://tender.es12.ru/telegram/webhook и проверяет
заголовок `X-Telegram-Bot-Api-Secret-Token` (без него — 403).

**Сейчас включён режим опроса** (с 15.11.2026): входящие от Telegram к серверу
не доходят («Connection timed out»). Токен, адрес пересыльщика и режим задаются на странице
«Настройки → Telegram» (хранятся в базе зашифрованными и важнее значений из `.env`).

Если в `info` видны ошибки доставки и сообщения боту не доходят — запасной режим:
`TELEGRAM_UPDATES_MODE=polling` в `.env`, затем `optimize`. Планировщик раз в минуту
запускает `telegram:poll`: он снимает webhook (`deleteWebhook`) и забирает сообщения
через `getUpdates` (ожидание 25 с) через пересыльщик.
