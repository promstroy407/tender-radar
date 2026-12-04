<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use RuntimeException;

/** Бот не знает, куда писать: владелец не привязал свой чат. */
class OwnerChatMissingException extends RuntimeException {}
