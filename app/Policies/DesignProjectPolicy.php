<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DesignProject;
use App\Models\User;

/**
 * Раздел «Проект» — внутренний инструмент, как сметы: только администраторы.
 */
class DesignProjectPolicy
{
    public function manage(User $user): bool
    {
        return $user->is_admin;
    }

    public function view(User $user, DesignProject $project): bool
    {
        return $user->is_admin;
    }

    public function update(User $user, DesignProject $project): bool
    {
        return $user->is_admin;
    }

    public function delete(User $user, DesignProject $project): bool
    {
        return $user->is_admin;
    }
}
