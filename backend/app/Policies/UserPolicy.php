<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Only the owner sees the team list (name, email, role of every user).
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === Role::Owner;
    }
}
