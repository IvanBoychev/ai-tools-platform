<?php

namespace App\Providers;

use App\Http\Middleware\RequirePassword;
use App\Listeners\AuditAuthEvents;
use App\Models\Tool;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\Routing\UrlGenerator;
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

        // `{tool}` only resolves to a tool the user may see. A tool that exists but is hidden
        // (pending or rejected, not theirs) fails exactly like a missing id: the same 404, so its
        // existence does not leak. This is a provider, not routes/api.php, on purpose: a cached
        // route file (`route:cache`) is not loaded again, and the scoping must never be lost.
        // Admin API: generous (the panel makes a handful of requests per page), but not unlimited,
        // because the owner's session is the most valuable one to steal (security review L3).
        RateLimiter::for('admin', fn (Request $request) => Limit::perMinute(120)->by(
            'admin|'.($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));

        Event::subscribe(AuditAuthEvents::class);

        Route::bind('tool', function (string $value): Tool {
            // `auth:sanctum` runs before bindings, so a guest never gets here through the API.
            // If a route is ever added without it, answer 401, not a 500 from a null user.
            $user = request()->user() ?? throw new AuthenticationException;

            return Tool::query()->visibleTo($user)->findOrFail($value);
        });
    }
}
