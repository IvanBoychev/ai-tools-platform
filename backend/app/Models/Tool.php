<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\ToolStatus;
use Database\Factories\ToolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * `user_id` is not mass-assignable: the creator is set explicitly with `creator()->associate()`.
 * The same goes for the review fields (`status`, `reviewed_by`, `reviewed_at`,
 * `rejection_reason`): only the methods below and the owner's approve/reject actions change them.
 */
#[Fillable(['name', 'url', 'documentation_url', 'description', 'usage', 'examples'])]
class Tool extends Model
{
    /** @use HasFactory<ToolFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => ToolStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * The tools the user may open by id: the owner sees all of them, everyone else sees approved
     * tools and their own (whatever their status). Used by the `{tool}` route binding, so a link from
     * the profile or the admin pages works. The catalogue list is NOT this rule: it uses `approved()`.
     *
     * @param  Builder<Tool>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->isOwner()) {
            return;
        }

        $query->where(function (Builder $visible) use ($user): void {
            $visible->where('tools.status', ToolStatus::Approved)
                ->orWhere('tools.user_id', $user->getKey());
        });
    }

    /**
     * Approved tools only: the catalogue for everyone (owner included), the tag filter and the
     * category counts are made of these.
     *
     * @param  Builder<Tool>  $query
     */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where('tools.status', ToolStatus::Approved);
    }

    /**
     * The same rule as `visibleTo()`, for a tool that is already loaded.
     */
    public function isVisibleTo(User $user): bool
    {
        return $user->isOwner()
            || $this->status === ToolStatus::Approved
            || $this->isCreatedBy($user);
    }

    public function isCreatedBy(User $user): bool
    {
        return $this->creator()->is($user);
    }

    /**
     * Status of a new tool: the owner's tools are approved right away (by the owner),
     * everyone else's wait for review. Does not save.
     */
    public function assignInitialStatus(User $creator): void
    {
        if ($creator->isOwner()) {
            $this->approveBy($creator);

            return;
        }

        $this->status = ToolStatus::Pending;
        $this->reviewed_by = null;
        $this->reviewed_at = null;
        $this->rejection_reason = null;
    }

    /**
     * The owner approves the tool (clears an earlier rejection reason). Does not save.
     */
    public function approveBy(User $owner): void
    {
        $this->status = ToolStatus::Approved;
        $this->reviewed_by = $owner->getKey();
        $this->reviewed_at = now();
        $this->rejection_reason = null;
    }

    /**
     * The owner rejects the tool and says why. Does not save.
     */
    public function rejectBy(User $owner, string $reason): void
    {
        $this->status = ToolStatus::Rejected;
        $this->reviewed_by = $owner->getKey();
        $this->reviewed_at = now();
        $this->rejection_reason = $reason;
    }

    /**
     * After a real change by someone other than the owner the tool goes back to review, so
     * an approved URL cannot be swapped silently. The owner's edits keep the status. Does not save.
     */
    public function resetReviewAfterEditBy(User $editor): void
    {
        if ($editor->isOwner()) {
            return;
        }

        $this->status = ToolStatus::Pending;
        $this->reviewed_by = null;
        $this->reviewed_at = null;
        $this->rejection_reason = null;
    }

    /**
     * Name contains the text. `%`, `_` and the escape character itself are matched literally.
     *
     * Laravel's `whereLike` does not escape wildcards, and a backslash escape would differ
     * between MySQL and SQLite string literals, so `!` is the escape character.
     *
     * @param  Builder<Tool>  $query
     */
    #[Scope]
    protected function nameContains(Builder $query, string $text): void
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);

        $query->whereRaw("tools.name LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
    }

    /**
     * Tools recommended for the role.
     *
     * @param  Builder<Tool>  $query
     */
    #[Scope]
    protected function recommendedFor(Builder $query, Role $role): void
    {
        $query->whereHas('roles', fn (Builder $roles) => $roles->where('role', $role->value));
    }

    /**
     * Tools in the category with the given slug.
     *
     * @param  Builder<Tool>  $query
     */
    #[Scope]
    protected function inCategory(Builder $query, string $slug): void
    {
        $query->whereHas('categories', fn (Builder $categories) => $categories->where('categories.slug', $slug));
    }

    /**
     * Tools with the tag that has the given slug.
     *
     * @param  Builder<Tool>  $query
     */
    #[Scope]
    protected function taggedWith(Builder $query, string $slug): void
    {
        $query->whereHas('tags', fn (Builder $tags) => $tags->where('tags.slug', $slug));
    }

    /**
     * Tools whose author has the given role (the admin list filter).
     *
     * @param  Builder<Tool>  $query
     */
    #[Scope]
    protected function authoredByRole(Builder $query, Role $role): void
    {
        $query->whereHas('creator', fn (Builder $creators) => $creators->where('role', $role->value));
    }

    /**
     * The rating summary for a page of tools in ONE statement: the average and the count of the
     * ratings, plus the viewer's own rating as a correlated subselect (`my_rating`). No query per row.
     * `RatingSummaryResource` reads the three attributes; it refuses a tool that was loaded without them.
     *
     * @param  Builder<Tool>  $query
     */
    #[Scope]
    protected function withRatingSummary(Builder $query, User $viewer): void
    {
        // `withAvg` / `withCount` set the columns to `tools.*` first, the subselect is then appended.
        $query->withAvg('ratings', 'rating')
            ->withCount('ratings')
            ->addSelect([
                'my_rating' => ToolRating::query()
                    ->select('rating')
                    ->whereColumn('tool_ratings.tool_id', 'tools.id')
                    ->where('tool_ratings.user_id', $viewer->getKey())
                    ->limit(1),
            ]);
    }

    /**
     * Read the rating summary of this one loaded tool for the viewer, through the same scope the list
     * uses (one definition of "average, count, mine"). Used after a write and on the detail page.
     */
    public function loadRatingSummaryFor(User $viewer): static
    {
        $fresh = static::query()->whereKey($this->getKey())->withRatingSummary($viewer)->firstOrFail();

        foreach (['ratings_avg_rating', 'ratings_count', 'my_rating'] as $attribute) {
            $this->setAttribute($attribute, $fresh->getAttribute($attribute));
        }

        return $this;
    }

    /**
     * Tools added by the given user.
     *
     * @param  Builder<Tool>  $query
     */
    #[Scope]
    protected function createdBy(Builder $query, User $user): void
    {
        $query->whereBelongsTo($user, 'creator');
    }

    /**
     * The user who added the tool (null once that user is removed).
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The owner who approved or rejected the tool (null while pending or once that user is removed).
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /**
     * The roles this tool is recommended for (rows of `tool_roles`).
     *
     * @return HasMany<ToolRole, $this>
     */
    public function roles(): HasMany
    {
        return $this->hasMany(ToolRole::class);
    }

    /**
     * One rating per user (`unique(tool_id, user_id)`). Kept when the tool goes back to pending.
     *
     * @return HasMany<ToolRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(ToolRating::class);
    }

    /**
     * @return HasMany<ToolComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ToolComment::class);
    }

    /**
     * Screenshots in display order.
     *
     * @return HasMany<ToolImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ToolImage::class)->orderBy('sort_order')->orderBy('id');
    }
}
