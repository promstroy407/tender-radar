<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Закупки и контакты заказчиков, как и тендеры, видят только администраторы.
 */
class PurchaseNoticePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin;
    }
}
