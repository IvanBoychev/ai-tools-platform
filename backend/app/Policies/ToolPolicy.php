<?php

namespace App\Policies;

use App\Models\Tool;
use App\Models\User;
use Illuminate\Auth\Access\Response;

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

    /**
     * Rate (or remove the rating of) a tool: anyone who can see it, except its author, so nobody
     * promotes their own tool (Day 5, D3). The owner may rate other people's tools, not their own.
     * Whether the tool is approved is a 422 (`RequiresApprovedTool`), not a policy answer.
     */
    public function rate(User $user, Tool $tool): Response
    {
        if ($tool->isCreatedBy($user)) {
            return Response::deny('Не можеш да оценяваш собствения си инструмент.');
        }

        // A hidden tool never gets here (the `{tool}` binding is a 404 first); this is the second line of defence.
        return $tool->isVisibleTo($user) ? Response::allow() : Response::deny();
    }

    /**
     * Read and write comments on a tool: anyone who can see it, its author included (to answer
     * questions). Whether the tool is approved is a 422 (`RequiresApprovedTool`).
     */
    public function comment(User $user, Tool $tool): bool
    {
        return $tool->isVisibleTo($user);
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
