<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every path the SPA calls answers JSON, whatever the `Accept` header says (Day 5, Stage 2).
 *
 * Fortify decides "JSON or redirect" with `wantsJson()` and Laravel's `password.confirm` with
 * `expectsJson()`, both from the `Accept` header. The SPA always sends `Accept: application/json`,
 * but curl, a form post or a probe does not, and then the redirect branches run. With
 * `views => false` the routes `two-factor.login` and `password.confirm` do not exist, so a failed
 * challenge or an unconfirmed password was a 500 (`RouteNotFoundException`); the other branches
 * redirected to `/home`, `/` or an HTML error page.
 *
 * Setting the header (only when it is not already JSON) makes Fortify, `password.confirm`, the
 * validation, throttle, auth, CSRF and 405 renderers all take their JSON branch, with the status
 * codes the SPA already gets. A JSON request is not touched. CORS is not touched either:
 * `HandleCors` runs on the same paths and does not read `Accept`.
 *
 * The paths are the CORS paths (`config/cors.php`): they are exactly "the paths the browser calls".
 * It runs first in the global stack (`bootstrap/app.php`), so exceptions raised by later global
 * middleware (CSRF, routing) are rendered as JSON too.
 */
class ForceJsonResponse
{
    /**
     * @return list<string>
     */
    public static function paths(): array
    {
        return array_values(config('cors.paths', []));
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->wantsJson() && $request->is(...self::paths())) {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }
}
