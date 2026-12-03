<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Tool;
use App\Models\User;

/**
 * Any logged-in user may browse and add tools; only the creator or an `owner`
 * may change or remove one. A tool without a creator can only be changed by an owner.
 *
 * `update` and `delete` are written out separately on purpose: they may diverge later.
 */
class ToolPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Tool $tool): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Tool $tool): bool
    {
        return $user->role === Role::Owner || $tool->creator()->is($user);
    }

    public function delete(User $user, Tool $tool): bool
    {
        return $user->role === Role::Owner || $tool->creator()->is($user);
    }
}
