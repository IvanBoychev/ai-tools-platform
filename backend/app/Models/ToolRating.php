<?php

namespace App\Models;

use Database\Factories\ToolRatingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One user's 1-5 rating of one tool (`unique(tool_id, user_id)`). Written only by
 * `ToolRatingController` with an upsert, so nothing here is mass-assignable.
 *
 * Deliberately no `$touches = ['tool']`: a rating must never move `tools.updated_at`, the version the
 * owner's approve/reject is checked against.
 */
class ToolRating extends Model
{
    /** @use HasFactory<ToolRatingFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Tool, $this>
     */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    /**
     * The rater (null once that user is removed: the rating stays).
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
