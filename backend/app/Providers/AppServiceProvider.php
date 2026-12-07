<?php

namespace App\Providers;

use App\Http\Middleware\RequirePassword;
use App\Listeners\AuditAuthEvents;
use App\Models\Tool;
use App\Models\ToolComment;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Same wiring as the framework's own binding (`AuthServiceProvider`), for our subclass:
        // without it the container would build it with the default timeout of 3 hours instead of
        // `auth.password_timeout` (15 minutes). `PasswordConfirmationTest` pins the 15 minutes.
        $this->app->bind(RequirePassword::class, fn ($app) => new RequirePassword(
            $app[ResponseFactory::class],
            $app[UrlGenerator::class],
            $app['config']->get('auth.password_timeout'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Flat JSON for every resource (no "data" wrapper). Paginated lists still
        // return `{ data, links, meta }`: Laravel always wraps those.
        JsonResource::withoutWrapping();

        // Admin API: generous (the panel makes a handful of requests per page), but not unlimited,
        // because the owner's session is the most valuable one to steal (security review L3).
        RateLimiter::for('admin', fn (Request $request) => Limit::perMinute(120)->by(
            'admin|'.($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));

        // Writing comments: 10 a minute per user (Day 5, D4). Editing has its own, more generous limit, so a
        // person fixing a typo is not locked out and a script cannot rewrite thousands of comments an hour.
        // Both answer with the Bulgarian 429 from bootstrap/app.php. Keys differ, so the buckets are separate.
        RateLimiter::for('comments', fn (Request $request) => Limit::perMinute(10)->by(
            'comments|'.($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));
        RateLimiter::for('comment-edits', fn (Request $request) => Limit::perMinute(30)->by(
            'comment-edits|'.($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));

        // Rating writes (PUT and DELETE share one bucket, so switching between them is no way round it): 30 a
        // minute per user. One row per user and tool means nothing to flood, but an unthrottled write loop is
        // still free CPU (Stage 4a security review L3).
        RateLimiter::for('ratings', fn (Request $request) => Limit::perMinute(30)->by(
            'ratings|'.($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));

        Event::subscribe(AuditAuthEvents::class);

        // `{tool}` only resolves to a tool the user may see. A tool that exists but is hidden
        // (pending or rejected, not theirs) fails exactly like a missing id: the same 404, so its
        // existence does not leak. This is a provider, not routes/api.php, on purpose: a cached
        // route file (`route:cache`) is not loaded again, and the scoping must never be lost.
        Route::bind('tool', function (string $value): Tool {
            // `auth:sanctum` runs before bindings, so a guest never gets here through the API.
            // If a route is ever added without it, answer 401, not a 500 from a null user.
            $user = request()->user() ?? throw new AuthenticationException;

            return Tool::query()->visibleTo($user)->findOrFail($this->idOrNotFound($value, Tool::class));
        });

        // `{comment}` resolves only THROUGH a tool the user may see, so a comment on a hidden tool fails exactly
        // like a missing id (the same fixed 404). Checking the comment id alone would let anyone read, edit or
        // delete a comment on a pending tool by guessing ids. Same reasons as `{tool}` for living here.
        Route::bind('comment', function (string $value): ToolComment {
            $user = request()->user() ?? throw new AuthenticationException;

            return ToolComment::query()
                ->whereHas('tool', fn (Builder $tools) => $tools->visibleTo($user))
                ->with('tool')
                ->findOrFail($this->idOrNotFound($value, ToolComment::class));
        });
    }

    /**
     * Only digits are an id. MySQL compares `id = '1abc'` as the number 1, so `/api/comments/1abc` would reach
     * comment 1 (and one resource would have endless URLs); SQLite does not, so only CI would show it. Anything
     * else is the same fixed 404 as a missing id (security review of Stage 4a, L7).
     *
     * @param  class-string<Model>  $model
     */
    private function idOrNotFound(string $value, string $model): string
    {
        if (! ctype_digit($value)) {
            throw (new ModelNotFoundException)->setModel($model, [$value]);
        }

        return $value;
    }
}
