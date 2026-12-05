<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Coarse gate per route group: `->middleware('role:owner')` or `role:owner,pm` (any listed role).
 * Policies stay the per-object rule (`docs/specs/day-4-security.md`, D6).
 *
 * The role names are checked against the `Role` enum on every request, so a typo in a route
 * definition throws instead of quietly locking everyone out (or letting the wrong people in).
 * It must run before route model binding (see `bootstrap/app.php`): a non-owner then gets 403
 * for any id, and cannot tell a hidden tool from a missing one.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowed = array_map(Role::from(...), $roles);

        $user = $request->user() ?? throw new AuthenticationException;

        abort_unless(
            in_array($user->role, $allowed, true),
            Response::HTTP_FORBIDDEN,
            'Нямате достъп до тази част от приложението.',
        );

        return $next($request);
    }
}
