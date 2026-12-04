<?php

namespace App\Models;

use App\Enums\Role;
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
 */
#[Fillable(['name', 'url', 'documentation_url', 'description', 'usage', 'examples'])]
class Tool extends Model
{
    /** @use HasFactory<ToolFactory> */
    use HasFactory;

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
     * Screenshots in display order.
     *
     * @return HasMany<ToolImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ToolImage::class)->orderBy('sort_order')->orderBy('id');
    }
}
