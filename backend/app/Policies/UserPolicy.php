<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Only the owner sees the team list (name, email, role of every user) and resets someone's 2FA.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === Role::Owner;
    }

    /**
     * Clear another user's 2FA (lost phone and lost recovery codes). Never one's own: an attacker
     * with an owner session would otherwise remove the owner's 2FA with just the password.
     * The route group also requires the `owner` role; this is the per-object rule.
     */
    public function resetTwoFactor(User $user, User $target): Response
    {
        if (! $user->isOwner()) {
            return Response::deny();
        }

        return $user->is($target)
            ? Response::deny('Не можете да нулирате собствената си двуфакторна защита.')
            : Response::allow();
    }
}
