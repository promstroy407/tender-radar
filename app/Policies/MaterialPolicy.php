<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Material;
use App\Models\User;

/** Справочник материалов и ссылки на магазины правят только администраторы. */
class MaterialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin;
    }

    public function update(User $user, Material $material): bool
    {
        return $user->is_admin;
    }
}
