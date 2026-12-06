<?php

namespace Tests\Feature\Http;

use App\Enums\Role;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RequirePassword;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * Every path the SPA calls answers JSON, with or without `Accept: application/json` (Day 5, Stage 2,
 * item 1). Fortify picks "JSON or redirect" with `wantsJson()` and Laravel's `password.confirm` with
 * `expectsJson()`; with `views => false` the routes `two-factor.login` and `password.confirm` do not
 * exist, so the redirect branch is a `RouteNotFoundException` (500), and the others redirect to
 * `/home`, `/` or an HTML error page. `ForceJsonResponse` makes those branches unreachable.
 *
 * Each case sends the same request three ways (no Accept header, a browser's, curl's) and expects
 * the status the JSON request gets, as JSON, never a redirect and never a 500.
 */
class AuthRoutesAnswerJsonTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    private const ORIGIN = 'http://localhost:8200';

    /**
     * @return array<string, array{string}>
     */
    public static function nonJsonAccepts(): array
    {
        return [
            // `call()` builds the request with Symfony's `Request::create()`, which fills in a browser's
            // Accept when none is given, so "no header" cannot be sent here: an empty one is the nearest.
            // A request with no Accept header at all is tested on the middleware itself (below).
            'an empty Accept header' => [''],
            'a browser' => ['text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'],
            'curl' => ['*/*'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $server
     */
    private function send(string $method, string $uri, ?string $accept, array $data = [], array $server = []): TestResponse
    {
        if ($accept !== null) {
            $server['HTTP_ACCEPT'] = $accept;
        }

        return $this->call($method, $uri, $data, [], [], $server);
    }

    private function assertAnswer(TestResponse $response, int $status, string $what): TestResponse
    {
        $this->assertSame($status, $response->getStatusCode(), "{$what}: expected {$status}, got {$response->getStatusCode()}");
        $this->assertFalse($response->isRedirection(), "{$what}: a redirect");

        if ($status !== 204) {
            $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'), "{$what}: not JSON");
        }

        return $response;
    }

    // --- login -------------------------------------------------------------------------------

    #[DataProvider('nonJsonAccepts')]
    public function test_login_of_a_user_with_2fa_asks_for_the_challenge(?string $accept): void
    {
        $user = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();

        $response = $this->assertAnswer(
            $this->send('POST', '/login', $accept, ['email' => $user->email, 'password' => 'password']),
            200,
            'login with 2FA',
        );

        $response->assertExactJson(['two_factor' => true]);
        $this->assertGuest();
    }

    #[DataProvider('nonJsonAccepts')]
    public function test_login_without_2fa_logs_in(?string $accept): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();

        $this->assertAnswer(
            $this->send('POST', '/login', $accept, ['email' => $user->email, 'password' => 'password']),
            200,
            'login without 2FA',
        )->assertExactJson(['two_factor' => false]);

        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('nonJsonAccepts')]
    public function test_a_wrong_password_is_422(?string $accept): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();

        $this->assertAnswer(
            $this->send('POST', '/login', $accept, ['email' => $user->email, 'password' => 'nope']),
            422,
            'wrong password',
        )->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    #[DataProvider('nonJsonAccepts')]
    public function test_the_login_limit_is_429_in_bulgarian(?string $accept): void
    {
        $this->freezeTime();
        $user = User::factory()->withRole(Role::Qa)->create();

        foreach (range(1, 5) as $attempt) {
            $this->send('POST', '/login', $accept, ['email' => $user->email, 'password' => 'nope']);
        }

        $this->assertAnswer(
            $this->send('POST', '/login', $accept, ['email' => $user->email, 'password' => 'nope']),
            429,
            'sixth login',
        )->assertJsonFragment(['message' => 'Твърде много опити. Опитайте отново след 60 сек.']);
    }

    // --- logout and the password status ----------------------------------------------------------

    #[DataProvider('nonJsonAccepts')]
    public function test_logout_is_204_and_for_a_guest_401(?string $accept): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();

        $this->actingAs($user);
        $this->assertAnswer($this->send('POST', '/logout', $accept), 204, 'logout');
        $this->assertGuest();

        $this->forgetLogin();
        $this->assertAnswer($this->send('POST', '/logout', $accept), 401, 'logout as a guest');
    }

    #[DataProvider('nonJsonAccepts')]
    public function test_the_password_status_is_json_and_for_a_guest_401(?string $accept): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();

        $this->assertAnswer($this->send('GET', '/user/confirmed-password-status', $accept), 401, 'status as a guest');

        $this->actingAs($user);
        $this->assertAnswer($this->send('GET', '/user/confirmed-password-status', $accept), 200, 'status')
            ->assertExactJson(['confirmed' => false]);
    }

    #[DataProvider('nonJsonAccepts')]
    public function test_confirm_password_answers_201_422_and_429(?string $accept): void
    {
        $this->freezeTime();
        $user = User::factory()->withRole(Role::Qa)->create();
        $this->actingAs($user);

        $this->assertAnswer($this->send('POST', '/user/confirm-password', $accept, ['password' => 'password']), 201, 'confirm');

        foreach (range(1, 5) as $attempt) {
            $this->assertAnswer($this->send('POST', '/user/confirm-password', $accept, ['password' => 'nope']), 422, 'wrong confirmation')
                ->assertJsonValidationErrors('password');
        }

        $this->assertAnswer($this->send('POST', '/user/confirm-password', $accept, ['password' => 'nope']), 429, 'sixth wrong confirmation')
            ->assertJsonFragment(['message' => 'Твърде много опити. Опитайте отново след 60 сек.']);
    }

    // --- the 2FA challenge -------------------------------------------------------------------------

    #[DataProvider('nonJsonAccepts')]
    public function test_a_wrong_code_or_recovery_code_in_the_challenge_is_422(?string $accept): void
    {
        $user = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $this->send('POST', '/login', $accept, ['email' => $user->email, 'password' => 'password']);

        $this->assertAnswer($this->send('POST', '/two-factor-challenge', $accept, ['code' => '000000']), 422, 'wrong code')
            ->assertJsonValidationErrors('code');
        $this->assertAnswer($this->send('POST', '/two-factor-challenge', $accept, ['recovery_code' => 'nope']), 422, 'wrong recovery code')
            ->assertJsonValidationErrors('recovery_code');
        $this->assertGuest();
    }

    #[DataProvider('nonJsonAccepts')]
    public function test_the_challenge_without_the_password_step_is_422(?string $accept): void
    {
        $this->assertAnswer($this->send('POST', '/two-factor-challenge', $accept, ['code' => $this->totp()]), 422, 'no password step');
        $this->assertGuest();
    }

    #[DataProvider('nonJsonAccepts')]
    public function test_a_right_code_in_the_challenge_is_204(?string $accept): void
    {
        $user = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $this->send('POST', '/login', $accept, ['email' => $user->email, 'password' => 'password']);

        $this->assertAnswer($this->send('POST', '/two-factor-challenge', $accept, ['code' => $this->totp()]), 204, 'right code');
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('nonJsonAccepts')]
    public function test_the_challenge_limit_is_429(?string $accept): void
    {
        $this->freezeTime();
        $user = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $this->send('POST', '/login', $accept, ['email' => $user->email, 'password' => 'password']);

        foreach (range(1, 5) as $attempt) {
            $this->assertAnswer($this->send('POST', '/two-factor-challenge', $accept, ['code' => '000000']), 422, 'wrong code');
        }

        $this->assertAnswer($this->send('POST', '/two-factor-challenge', $accept, ['code' => '000000']), 429, 'sixth wrong code');
    }

    // --- password.confirm in front of the sensitive routes ----------------------------------------------

    #[DataProvider('nonJsonAccepts')]
    public function test_every_password_confirm_route_answers_423(?string $accept): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $target = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        // `asSpa()` only configures Sanctum's stateful domain here; its Referer header is lost in `call()`
        // (see below), so the walk sends the Referer itself.
        $this->asSpa()->actingAs($owner);

        $checked = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $guarded = collect(app('router')->gatherRouteMiddleware($route))
                ->contains(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, RequirePassword::class));

            if (! $guarded) {
                continue;
            }

            $uri = '/'.preg_replace('/\{[^}]+\}/', (string) $target->id, ltrim($route->uri(), '/'));

            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                // `call()` ignores `withHeaders()`, so the SPA's Referer (what makes Sanctum start a session
                // for `api/*`) goes in explicitly.
                $response = $this->send($method, $uri, $accept, [], ['HTTP_REFERER' => self::ORIGIN.'/']);

                $this->assertAnswer($response, 423, "{$method} {$uri}")
                    ->assertExactJson(['message' => 'Потвърди паролата си, за да продължиш.']);
                $checked[] = "{$method} {$uri}";
            }
        }

        // The 2FA setup is 7 Fortify routes, plus the settings update and the 2FA reset of the admin API.
        $this->assertGreaterThanOrEqual(9, count($checked), 'Routes walked: '.implode(', ', $checked));
    }

    // --- errors raised before a controller runs -----------------------------------------------------------

    #[DataProvider('nonJsonAccepts')]
    public function test_a_wrong_method_on_an_auth_path_is_405(?string $accept): void
    {
        $this->assertAnswer($this->send('GET', '/login', $accept), 405, 'GET /login');
        $this->assertAnswer($this->send('GET', '/two-factor-challenge', $accept), 405, 'GET /two-factor-challenge');
    }

    #[DataProvider('nonJsonAccepts')]
    public function test_a_missing_csrf_token_is_419(?string $accept): void
    {
        // The CSRF middleware is switched off while the environment is `testing`.
        $this->app['env'] = 'local';

        $this->assertAnswer($this->send('POST', '/login', $accept, ['email' => 'a@b.test', 'password' => 'x']), 419, 'login without a CSRF token');
    }

    // --- the middleware itself ------------------------------------------------------------------------------------

    public function test_a_request_with_no_accept_header_at_all_is_forced_to_json(): void
    {
        $request = Request::create('/login', 'POST');
        $request->headers->remove('Accept');
        $this->assertFalse($request->headers->has('Accept'), 'the request really has no Accept header');

        $this->assertSame('application/json', $this->acceptSeenByTheApp($request));
    }

    public function test_a_json_request_and_a_path_the_spa_does_not_call_are_left_alone(): void
    {
        $json = Request::create('/login', 'POST', server: ['HTTP_ACCEPT' => 'application/json, text/plain']);
        $this->assertSame('application/json, text/plain', $this->acceptSeenByTheApp($json));

        $welcomePage = Request::create('/', 'GET');
        $browserAccept = $welcomePage->headers->get('Accept');
        $this->assertSame($browserAccept, $this->acceptSeenByTheApp($welcomePage));
    }

    /** The `Accept` header the application sees after `ForceJsonResponse` ran. */
    private function acceptSeenByTheApp(Request $request): ?string
    {
        $seen = null;

        (new ForceJsonResponse)->handle($request, function (Request $passed) use (&$seen) {
            $seen = $passed->headers->get('Accept');

            return new Response;
        });

        return $seen;
    }

    // --- CORS is the same for a non-JSON request ------------------------------------------------------------

    public function test_a_non_json_request_gets_the_same_cors_headers_as_a_json_one(): void
    {
        config(['cors.allowed_origins' => [self::ORIGIN]]);
        $user = User::factory()->withRole(Role::Qa)->create();

        $cases = [
            'wrong password' => ['POST', '/login', ['email' => $user->email, 'password' => 'nope'], []],
            'guest session probe' => ['GET', '/api/user', [], []],
            'challenge without a password step' => ['POST', '/two-factor-challenge', ['code' => '000000'], []],
            'preflight' => ['OPTIONS', '/two-factor-challenge', [], [
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-xsrf-token',
            ]],
        ];

        foreach ($cases as $name => [$method, $uri, $data, $server]) {
            $server += ['HTTP_ORIGIN' => self::ORIGIN];
            $json = $this->send($method, $uri, 'application/json', $data, $server);
            $plain = $this->send($method, $uri, '*/*', $data, $server);

            $this->assertSame(self::ORIGIN, $plain->headers->get('Access-Control-Allow-Origin'), "{$name}: allowed origin");
            $this->assertSame('true', $plain->headers->get('Access-Control-Allow-Credentials'), "{$name}: credentials");

            foreach (['Access-Control-Allow-Origin', 'Access-Control-Allow-Credentials', 'Access-Control-Expose-Headers', 'Access-Control-Allow-Methods', 'Access-Control-Allow-Headers', 'Access-Control-Max-Age', 'Vary'] as $header) {
                $this->assertSame($json->headers->get($header), $plain->headers->get($header), "{$name}: {$header}");
            }
        }
    }

    // --- nothing the SPA calls is left out --------------------------------------------------------------------

    public function test_every_route_is_either_forced_to_json_or_listed_here_as_not_an_spa_route(): void
    {
        // Not called by the SPA: the Blade welcome page, the health check, Laravel's local file route
        // and the Boost browser log endpoint (local only).
        $notSpaRoutes = ['/', 'up', 'storage/{path}', '_boost/browser-logs'];

        $unclassified = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = ltrim($route->uri(), '/') ?: '/';

            if (! in_array($uri, $notSpaRoutes, true) && ! Str::is(ForceJsonResponse::paths(), $uri)) {
                $unclassified[] = implode('|', array_diff($route->methods(), ['HEAD', 'OPTIONS']))." {$uri}";
            }
        }

        // A new Fortify feature or SPA route lands here until someone decides on purpose: add its path
        // to `config/cors.php` (CORS and forced JSON, the SPA calls it) or to the list above.
        $this->assertSame([], $unclassified, 'Routes that neither get forced JSON nor are listed as non-SPA routes');
    }
}
