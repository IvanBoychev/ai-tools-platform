<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locks a user who MUST have 2FA but has no **confirmed** one out of the API
 * (`docs/specs/day-4-security.md`, D3). Who must: the owner always, everyone when the
 * `two_factor_policy` setting is `all`.
 *
 * The answer is `403 {"message", "code": "two_factor_required"}`; the frontend sends the user to
 * the 2FA setup on that code. Only a confirmed 2FA counts: a secret that was generated but never
 * proved with a code (`two_factor_confirmed_at` null) does not.
 *
 * The allowlist is by placement, not by a list of paths here: the middleware is on every
 * authenticated API route except `GET /api/user` (who am I, needed to know the state). Fortify's
 * own routes (logout, password confirmation, 2FA setup) are not API routes and never get it.
 * `Tests\Feature\Http\Middleware\EnsureTwoFactorWhenRequiredTest` walks the route table and fails
 * when a route is not classified.
 *
 * It must run before route model binding (`bootstrap/app.php`), like `role`: otherwise a locked-out
 * user would get a 404 for a missing id and 403 for an existing one.
 */
class EnsureTwoFactorWhenRequired
{
    public const CODE = 'two_factor_required';

    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? throw new AuthenticationException;

        if ($this->settings->requiresTwoFactor($user) && ! $user->hasEnabledTwoFactorAuthentication()) {
            return new JsonResponse([
                'message' => 'Двуфакторната защита е задължителна за вашия профил. Включете я, за да продължите.',
                'code' => self::CODE,
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
