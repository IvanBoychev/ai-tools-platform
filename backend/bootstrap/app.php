<?php

use App\Http\Middleware\EnsureTwoFactorWhenRequired;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        // Every path the SPA calls (= the CORS paths) answers JSON even without `Accept: application/json`.
        // Without it Fortify's redirect branches run and `route('two-factor.login')` / `route('password.confirm')`
        // do not exist (`views => false`): a 500. First in the global stack so the 405 and 419 are JSON too.
        $middleware->prepend(ForceJsonResponse::class);

        // `role:owner` guards `/api/admin/*`. It must run before route model binding: otherwise a
        // non-owner calling `/api/admin/tools/{id}/approve` gets 404 for a hidden or missing tool
        // and 403 for a visible one, which tells them whether the tool exists.
        // `two-factor.required` has the same rule for the same reason: a user who is locked out until
        // they set up 2FA must get the same 403 for every id, not a 404 for a missing one.
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'two-factor.required' => EnsureTwoFactorWhenRequired::class,
        ]);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureUserHasRole::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureTwoFactorWhenRequired::class);

        // Login lives in the Next.js frontend, so there is no `login` route to redirect to.
        // Returning null for API requests makes the exception handler answer with a JSON 401.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : '/',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $wantsJson = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen($wantsJson);

        // Every rate limit (login, 2FA challenge, password confirmation, admin) answers in Bulgarian,
        // with the `Retry-After` and `X-RateLimit-*` headers the limiter set.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($wantsJson) {
            if (! $wantsJson($request)) {
                return null;
            }

            $seconds = $e->getHeaders()['Retry-After'] ?? null;

            return response()->json([
                'message' => $seconds === null
                    ? 'Твърде много опити. Опитайте отново по-късно.'
                    : "Твърде много опити. Опитайте отново след {$seconds} сек.",
            ], 429, $e->getHeaders());
        });
    })->create();
