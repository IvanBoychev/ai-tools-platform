<?php

namespace App\Policies;

use App\Models\Tool;
use App\Models\User;

/**
 * Any logged-in user may browse and add tools; only the creator or an `owner`
 * may change or remove one. A tool without a creator can only be changed by an owner.
 *
 * Which tools a user can see is `Tool::visibleTo()`. The `{tool}` route binding applies it
 * (a hidden tool is a 404 before any policy runs); `view` repeats the rule as a second line of defence.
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
        return $tool->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Review details (status, reason, reviewer time) are for the author and the owner only.
     */
    public function viewReview(User $user, Tool $tool): bool
    {
        return $user->isOwner() || $tool->isCreatedBy($user);
    }

    /**
     * Approve or reject (the admin API). The route group also requires the `owner` role; this is
     * the per-object rule.
     */
    public function review(User $user, Tool $tool): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, Tool $tool): bool
    {
        return $user->isOwner() || $tool->isCreatedBy($user);
    }

    public function delete(User $user, Tool $tool): bool
    {
        return $user->isOwner() || $tool->isCreatedBy($user);
    }
}
