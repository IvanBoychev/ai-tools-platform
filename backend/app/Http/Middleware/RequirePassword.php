<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword as FrameworkRequirePassword;

/**
 * The framework's `password.confirm` with the 423 body in Bulgarian (Day 5, Stage 2b, item 3).
 *
 * The English text is hard-coded in the framework's `handle()` as a finished response, not an
 * exception, so the exception handler cannot translate it. Everything else (the timeout, the
 * redirect for non-JSON requests) is the parent's. The frontend reacts to the 423 status only.
 *
 * Aliased as `password.confirm` in `bootstrap/app.php`, so Fortify's own routes use it too; it is
 * bound in `AppServiceProvider` with `auth.password_timeout`, like the framework does for its class.
 */
class RequirePassword extends FrameworkRequirePassword
{
    public const MESSAGE = 'Потвърди паролата си, за да продължиш.';

    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null)
    {
        if ($request->expectsJson() && $this->shouldConfirmPassword($request, $passwordTimeoutSeconds)) {
            return $this->responseFactory->json(['message' => self::MESSAGE], 423);
        }

        return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}
