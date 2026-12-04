<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Telegram Bot API. В московском дата-центре api.telegram.org недоступен,
    // поэтому запросы идут через пересыльщик: TELEGRAM_API_URL — его адрес
    // с секретным путём. Пусто — обычный https://api.telegram.org.
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'api_url' => env('TELEGRAM_API_URL'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        // webhook — Telegram сам присылает обновления; polling — запасной режим getUpdates.
        'updates_mode' => env('TELEGRAM_UPDATES_MODE', 'webhook'),
    ],

    // ЕИС (zakupki.gov.ru), сервис отдачи информации getDocsIP. Токен получателя данных
    // выдаётся на zakupki.gov.ru/pmd через Госуслуги; задаётся на странице «Настройки → ЕИС».
    'eis' => [
        'token' => env('EIS_TOKEN'),
        // int44.zakupki.gov.ru перестал отвечать (23.11.2026); сам WSDL сервиса ссылается на int.
        'url_44' => env('EIS_URL_44', 'https://int.zakupki.gov.ru/eis-integration/services/getDocsIP'),
    ],

    // Заявки с сайта es12.ru на POST /api/leads. Токен создаётся на сервере командой
    // php artisan leads:token; тот же владелец вписывает в .env сайта.
    'leads' => [
        'token' => env('LEADS_API_TOKEN'),
    ],

    // Сообщения и напоминания владельцу в Telegram на /api/owner-messages. Токен создаёт
    // php artisan owner-messages:token; владелец добавляет его в Claude как сетевой секрет среды.
    'owner_messages' => [
        'token' => env('OWNER_MESSAGES_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
