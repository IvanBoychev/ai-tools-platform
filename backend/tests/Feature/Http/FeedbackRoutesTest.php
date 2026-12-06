<?php

namespace Tests\Feature\Http;

use App\Http\Middleware\ForceJsonResponse;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pins how each of the six rating and comment routes (Day 5, Stage 4a) is classified, so a refactor of
 * routes/api.php cannot quietly drop a gate. The generic route walks (`EnsureTwoFactorWhenRequiredTest`,
 * `AuthRoutesAnswerJsonTest`, `CorsTest`) cover them too, because they all live under `api/*`.
 *
 * - authenticated (`auth:sanctum`) and behind `two-factor.required`: like every API route but `GET /api/user`;
 * - NOT behind `role:*`: moderation is per object, in the policies (the owner is not the only one who may call them);
 * - one `can:` per route, the throttle only where the spec asks for it.
 */
class FeedbackRoutesTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, string|null}>
     */
    public static function routes(): array
    {
        return [
            'PUT rating' => ['PUT', 'api/tools/{tool}/rating', 'can:rate,tool', 'throttle:ratings'],
            'DELETE rating' => ['DELETE', 'api/tools/{tool}/rating', 'can:rate,tool', 'throttle:ratings'],
            'GET comments' => ['GET', 'api/tools/{tool}/comments', 'can:view,tool', null],
            'POST comment' => ['POST', 'api/tools/{tool}/comments', 'can:comment,tool', 'throttle:comments'],
            'PATCH comment' => ['PATCH', 'api/comments/{comment}', 'can:update,comment', 'throttle:comment-edits'],
            'DELETE comment' => ['DELETE', 'api/comments/{comment}', 'can:delete,comment', null],
        ];
    }

    #[DataProvider('routes')]
    public function test_each_route_is_authenticated_two_factor_gated_policed_and_throttled_as_specified(
        string $method,
        string $uri,
        string $can,
        ?string $throttle,
    ): void {
        $middleware = $this->route($method, $uri)->gatherMiddleware();

        $this->assertContains('auth:sanctum', $middleware);
        $this->assertContains('two-factor.required', $middleware);
        $this->assertContains($can, $middleware);
        $this->assertSame(
            collect($middleware)->filter(fn (mixed $m): bool => is_string($m) && Str::startsWith($m, 'can:'))->count(),
            1,
            'exactly one policy check',
        );
        $this->assertSame([], array_values(array_filter($middleware, fn (mixed $m): bool => is_string($m) && str_starts_with($m, 'role:'))));
        $this->assertSame([], array_values(array_filter($middleware, fn (mixed $m): bool => $m === 'password.confirm')));

        $throttles = array_values(array_filter($middleware, fn (mixed $m): bool => is_string($m) && str_starts_with($m, 'throttle:')));
        $this->assertSame($throttle === null ? [] : [$throttle], $throttles);
    }

    public function test_the_write_throttles_are_separate_named_limiters(): void
    {
        $this->assertNotNull(RateLimiter::limiter('comments'));
        $this->assertNotNull(RateLimiter::limiter('comment-edits'));
        $this->assertNotNull(RateLimiter::limiter('ratings'));

        $request = Request::create('/');
        $request->setUserResolver(fn () => User::factory()->make(['id' => 7]));

        $create = RateLimiter::limiter('comments')($request);
        $edit = RateLimiter::limiter('comment-edits')($request);
        $rate = RateLimiter::limiter('ratings')($request);

        $this->assertSame(10, $create->maxAttempts);
        $this->assertSame(30, $edit->maxAttempts);
        $this->assertSame(30, $rate->maxAttempts);
        $this->assertSame(60, $create->decaySeconds);
        $this->assertSame(60, $edit->decaySeconds);
        $this->assertSame(60, $rate->decaySeconds);
        $this->assertCount(3, array_unique([$create->key, $edit->key, $rate->key]), 'one bucket per limiter');
    }

    public function test_the_routes_are_forced_to_json_like_every_api_path(): void
    {
        foreach (self::routes() as [$method, $uri]) {
            $this->assertTrue(Str::is(ForceJsonResponse::paths(), $uri), "{$method} {$uri} is not a JSON path");
        }
    }

    private function route(string $method, string $uri): Route
    {
        $found = collect(RouteFacade::getRoutes()->getRoutes())
            ->first(fn (Route $route): bool => $route->uri() === $uri && in_array($method, $route->methods(), true));

        $this->assertNotNull($found, "{$method} {$uri} is not registered");

        return $found;
    }
}
