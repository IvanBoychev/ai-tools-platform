<?php

use App\Http\Middleware\EnsureTwoFactorWhenRequired;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RequirePassword;
use App\Support\UniqueViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
            // Our subclass: the 423 body in Bulgarian. Fortify's routes use this alias too.
            'password.confirm' => RequirePassword::class,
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

        // The framework's English bodies, in Bulgarian (Day 5 Stage 2b, item 3). JSON requests only; the
        // frontend reacts to the status (and `code`), never to this text. Each callback returns null
        // for anything it does not own, so the default answer (and any message of our own) stays.
        //
        // 403 from a policy that says no without a message of its own ("This action is unauthorized.").
        // A policy that denies with a message (`Response::deny('…')`) keeps it.
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) use ($wantsJson) {
            $denied = $e->getPrevious();

            if (! $wantsJson($request) || ! $denied instanceof AuthorizationException || $denied->response()?->message() !== null) {
                return null;
            }

            return response()->json(['message' => 'Нямаш права за това действие.'], 403);
        });

        // 404 from route model binding. The framework's text names the model class and the id, also with
        // APP_DEBUG=false. A hidden tool and a missing id must stay byte-identical (Day 4): one fixed message.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($wantsJson) {
            if (! $wantsJson($request) || ! $e->getPrevious() instanceof ModelNotFoundException) {
                return null;
            }

            return response()->json(['message' => 'Не е намерено.'], 404);
        });

        // A unique index that validation could not see (another request won the race, or a stored row the
        // `unique` check does not match) is a 422 on the field, shaped like any validation error, not a 500.
        // Not reported either: it is an expected outcome of a race, not a fault. Indexes `UniqueViolation`
        // does not know stay a reported 500.
        $exceptions->dontReportWhen(
            fn (Throwable $e): bool => $e instanceof UniqueConstraintViolationException && UniqueViolation::errors($e) !== null,
        );
        $exceptions->render(function (UniqueConstraintViolationException $e, Request $request) use ($wantsJson) {
            $errors = $wantsJson($request) ? UniqueViolation::errors($e) : null;

            if ($errors === null) {
                return null;
            }

            return response()->json(['message' => array_values($errors)[0][0], 'errors' => $errors], 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($wantsJson) {
            return $wantsJson($request) ? response()->json(['message' => 'Не си влязъл в профила си.'], 401) : null;
        });

        // 419: the CSRF token (or the session behind it) is stale. The frontend retries once on its own.
        $exceptions->render(function (HttpException $e, Request $request) use ($wantsJson) {
            if (! $wantsJson($request) || ! $e->getPrevious() instanceof TokenMismatchException) {
                return null;
            }

            return response()->json(['message' => 'Сесията изтече. Презареди страницата.'], 419);
        });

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
