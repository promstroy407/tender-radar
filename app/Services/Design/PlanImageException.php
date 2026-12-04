<?php

declare(strict_types=1);

namespace App\Services\Design;

use RuntimeException;

/** План не удалось превратить в картинку — сообщение показывается пользователю. */
class PlanImageException extends RuntimeException {}
