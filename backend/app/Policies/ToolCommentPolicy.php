<?php

namespace App\Policies;

use App\Models\ToolComment;
use App\Models\User;

/**
 * Who may change a comment (Day 5, D4). Which comments a user can reach at all is the `{comment}` route
 * binding (only through a tool they can see); this is the per-object rule behind it, and it repeats the
 * visibility check as a second line of defence: a route that loads a comment some other way (no custom
 * binding) must not let an author edit or delete a comment on a tool that went back to review, and the `can`
 * flags must not say so either (security review of Stage 4a, L2). The binding eager-loads `tool`, and the
 * comment list sets it on every item, so this costs no query.
 *
 * - edit: the author only. The owner moderates by deleting, never by rewriting someone's words.
 * - delete: the author, or the owner (moderation; that case is audited by the controller).
 * A comment whose author was removed has no author, so only the owner can delete it.
 */
class ToolCommentPolicy
{
    public function update(User $user, ToolComment $comment): bool
    {
        return $comment->isWrittenBy($user) && $comment->tool->isVisibleTo($user);
    }

    public function delete(User $user, ToolComment $comment): bool
    {
        return ($comment->isWrittenBy($user) || $user->isOwner()) && $comment->tool->isVisibleTo($user);
    }
}
