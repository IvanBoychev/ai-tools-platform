<?php

namespace App\Models;

use Database\Factories\ToolCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A plain-text comment on a tool. Only `body` is mass-assignable: the tool and the author are set
 * with `associate()`, and `edited_at` only by the update action, so a request body can never choose
 * them (`user_id`, `tool_id`, `created_at`, `edited_at` are ignored).
 *
 * Deliberately no `$touches = ['tool']`: a comment must never move `tools.updated_at`, the version the
 * owner's approve/reject is checked against.
 */
#[Fillable(['body'])]
class ToolComment extends Model
{
    /** @use HasFactory<ToolCommentFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
        ];
    }

    /**
     * The comment was changed after it was posted (not just saved again).
     */
    public function isEdited(): bool
    {
        return $this->edited_at !== null;
    }

    /**
     * Write by this user (false for a comment whose author was removed).
     */
    public function isWrittenBy(User $user): bool
    {
        return $this->user_id !== null && $this->user_id === $user->getKey();
    }

    /**
     * @return BelongsTo<Tool, $this>
     */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    /**
     * The author (null once that user is removed: the comment stays).
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
