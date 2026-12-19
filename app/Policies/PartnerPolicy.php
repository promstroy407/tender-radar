<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Partner;
use App\Models\User;

/**
 * Партнёры — только администраторы, как сделки: в базе контакты фирм.
 */
class PartnerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin;
    }

    public function view(User $user, Partner $partner): bool
    {
        return $user->is_admin;
    }

    public function create(User $user): bool
    {
        return $user->is_admin;
    }

    public function update(User $user, Partner $partner): bool
    {
        return $user->is_admin;
    }
}
