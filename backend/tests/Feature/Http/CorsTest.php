<?php

namespace Tests\Feature\Http;

use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CORS for the SPA (Day 4, Stage 3b). The browser calls the API from another origin
 * (`localhost:8200` → `localhost:8201`), so every route it calls needs CORS headers, including
 * Fortify's own routes: they live outside `api/*`, and `config/cors.php` lists paths explicitly.
 * Missing it is invisible to every other backend test (they send no cross-origin browser requests)
 * and only shows up in a real browser as a blocked request.
 */
class CorsTest extends TestCase
{
    private const ORIGIN = 'http://localhost:8200';

    protected function setUp(): void
    {
        parent::setUp();

        config(['cors.allowed_origins' => [self::ORIGIN]]);
    }

    public function test_every_fortify_route_answers_the_spa_preflight(): void
    {
        $checked = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->getActionName(), 'Laravel\\Fortify\\Http\\Controllers')) {
                continue;
            }

            foreach ($this->methodsOf($route) as $method) {
                $this->preflight($this->uriOf($route), $method)
                    ->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)
                    ->assertHeader('Access-Control-Allow-Credentials', 'true');
                $checked++;
            }
        }

        // Guards the guard: the 2FA setup alone is 10 routes, so an empty walk would be a bug here.
        $this->assertGreaterThanOrEqual(10, $checked);
    }

    public function test_the_routes_the_login_screen_calls_are_covered(): void
    {
        foreach ([
            ['POST', '/login'],
            ['POST', '/logout'],
            ['POST', '/two-factor-challenge'],
            ['POST', '/user/confirm-password'],
            ['POST', '/user/two-factor-authentication'],
            ['DELETE', '/user/two-factor-authentication'],
            ['GET', '/api/user'],
            ['GET', '/sanctum/csrf-cookie'],
        ] as [$method, $uri]) {
            $this->preflight($uri, $method)->assertHeader('Access-Control-Allow-Origin', self::ORIGIN);
        }
    }

    public function test_another_origin_is_never_allowed(): void
    {
        $response = $this->options('/two-factor-challenge', [], [
            'Origin' => 'http://evil.example',
            'Access-Control-Request-Method' => 'POST',
        ]);

        // With exactly one allowed origin the CORS library always answers with THAT origin (not an
        // echo of the caller's), and the browser rejects the mismatch. So the header may be there;
        // what must never happen is the foreign origin being allowed.
        $allowed = $response->headers->get('Access-Control-Allow-Origin');
        $this->assertNotSame('http://evil.example', $allowed);
        $this->assertNotSame('*', $allowed);
        $this->assertContains($allowed, [null, self::ORIGIN]);
    }

    /**
     * What a browser sends before a credentialed cross-origin write.
     */
    private function preflight(string $uri, string $method): TestResponse
    {
        return $this->options($uri, [], [
            'Origin' => self::ORIGIN,
            'Access-Control-Request-Method' => $method,
            'Access-Control-Request-Headers' => 'content-type,x-xsrf-token',
        ]);
    }

    /**
     * @return list<string>
     */
    private function methodsOf(IlluminateRoute $route): array
    {
        return array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));
    }

    private function uriOf(IlluminateRoute $route): string
    {
        // Route parameters do not matter for CORS; any value will do.
        return '/'.preg_replace('/\{[^}]+\}/', '1', ltrim($route->uri(), '/'));
    }
}
