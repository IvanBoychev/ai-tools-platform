<?php

namespace Tests\Feature\Http\Middleware;

use App\Enums\Role;
use App\Enums\TwoFactorPolicy;
use App\Http\Middleware\EnsureTwoFactorWhenRequired;
use App\Models\Setting;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as RouteFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * `two-factor.required` (Day 4, D3): who is locked out, what stays reachable, and that no route
 * slips through. This is the main 2FA bypass surface, so the route table is walked, not assumed.
 */
class EnsureTwoFactorWhenRequiredTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    private const LOCKED = [
        'message' => 'Двуфакторната защита е задължителна за вашия профил. Включете я, за да продължите.',
        'code' => 'two_factor_required',
    ];

    /**
     * Policy × role × 2FA state: 2 × 6 × 3 cases.
     *
     * @return array<string, array{TwoFactorPolicy, Role, string}>
     */
    public static function matrix(): array
    {
        $cases = [];
        foreach (TwoFactorPolicy::cases() as $policy) {
            foreach (Role::cases() as $role) {
                foreach (['none', 'unconfirmed', 'confirmed'] as $state) {
                    $cases["policy {$policy->value}, {$role->value}, 2FA {$state}"] = [$policy, $role, $state];
                }
            }
        }

        return $cases;
    }

    private function userWith(Role $role, string $state): User
    {
        $factory = User::factory()->withRole($role);

        return match ($state) {
            'none' => $factory->withoutTwoFactor()->create(),
            'unconfirmed' => $factory->withUnconfirmedTwoFactor()->create(),
            'confirmed' => $factory->withTwoFactor()->create(),
        };
    }

    #[DataProvider('matrix')]
    public function test_who_is_locked_out_follows_the_policy_the_role_and_a_confirmed_2fa(TwoFactorPolicy $policy, Role $role, string $state): void
    {
        $this->setTwoFactorPolicy($policy);
        $user = $this->userWith($role, $state);
        $mustHave2fa = $role === Role::Owner || $policy === TwoFactorPolicy::All;

        $response = $this->actingAs($user)->getJson('/api/tools');

        if ($mustHave2fa && $state !== 'confirmed') {
            $response->assertForbidden()->assertExactJson(self::LOCKED);
        } else {
            $response->assertOk();
        }
        // Always reachable: how the frontend finds out where the user stands.
        $this->getJson('/api/user')->assertOk();
    }

    public function test_the_owner_role_is_always_required_whatever_the_setting_says(): void
    {
        $this->setTwoFactorPolicy(TwoFactorPolicy::Owner);
        $owner = User::factory()->withRole(Role::Owner)->withoutTwoFactor()->create();

        $this->actingAs($owner)->getJson('/api/tools')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    }

    public function test_an_unknown_stored_policy_is_treated_as_the_strictest(): void
    {
        Setting::query()->insert(['key' => 'two_factor_policy', 'value' => 'garbage', 'created_at' => now(), 'updated_at' => now()]);
        $qa = User::factory()->withRole(Role::Qa)->create();

        $this->actingAs($qa)->getJson('/api/tools')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    }

    public function test_every_api_route_except_the_current_user_is_locked_for_an_owner_without_2fa(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->withoutTwoFactor()->create();
        $this->actingAs($owner);
        $checked = 0;

        foreach ($this->apiRoutes() as $route) {
            if ($route->uri() === 'api/user') {
                continue;
            }
            // An id that does not exist: the gate must answer before the model is looked up.
            $uri = '/'.preg_replace('/\{[^}]+\}/', '999999', $route->uri());

            $this->json($route->methods()[0], $uri)
                ->assertForbidden("{$route->methods()[0]} {$uri}")
                ->assertExactJson(self::LOCKED);
            $checked++;
        }

        $this->assertGreaterThanOrEqual(15, $checked);
    }

    public function test_the_gate_runs_before_route_model_binding(): void
    {
        $hidden = Tool::factory()->pending()->create();
        $locked = User::factory()->withRole(Role::Owner)->withoutTwoFactor()->create();

        // A locked owner learns nothing about ids: existing, hidden and missing look the same.
        foreach ([$hidden->id, 999999] as $id) {
            $this->actingAs($locked)->postJson("/api/admin/tools/{$id}/approve")->assertForbidden()->assertExactJson(self::LOCKED);
        }
        $this->actingAs($locked)->postJson('/api/admin/users/999999/two-factor/reset')->assertForbidden()->assertExactJson(self::LOCKED);

        // With a 2FA the same missing id is an ordinary 404.
        $this->actingAs(User::factory()->withRole(Role::Owner)->create())
            ->postJson('/api/admin/tools/999999/approve', ['updated_at' => now()->toJSON()])
            ->assertNotFound();
    }

    public function test_the_middleware_is_before_route_model_binding_in_the_priority_list(): void
    {
        $priority = $this->app->make(Kernel::class)->getMiddlewarePriority();

        $this->assertContains(EnsureTwoFactorWhenRequired::class, $priority);
        $this->assertLessThan(
            array_search(SubstituteBindings::class, $priority, true),
            array_search(EnsureTwoFactorWhenRequired::class, $priority, true),
        );
    }

    public function test_every_authenticated_api_route_has_the_gate_except_the_current_user(): void
    {
        $routes = $this->apiRoutes();
        $this->assertGreaterThanOrEqual(15, $routes->count());

        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth:sanctum', $middleware, "{$route->uri()} has no authentication");

            if ($route->uri() === 'api/user') {
                $this->assertNotContains('two-factor.required', $middleware);
            } else {
                $this->assertContains('two-factor.required', $middleware, "{$route->uri()} ({$route->methods()[0]}) can be used without 2FA");
            }
        }
    }

    public function test_the_authenticated_fortify_routes_are_exactly_the_expected_allowlist(): void
    {
        // These carry no `two-factor.required` and must stay reachable for a user who has to set 2FA up.
        // A feature switched on later (profile, passwords, passkeys...) adds routes and fails here,
        // so someone has to decide on purpose whether a locked-out user may use them.
        $names = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with($route->getActionName(), 'Laravel\\Fortify\\')
                && collect($route->gatherMiddleware())->contains(fn (string $m): bool => str_starts_with($m, 'auth:')))
            ->map(fn (Route $route): string => $route->getName())
            ->sort()->values()->all();

        $this->assertSame([
            'logout',
            'password.confirm.store',
            'password.confirmation',
            'two-factor.confirm',
            'two-factor.disable',
            'two-factor.enable',
            'two-factor.qr-code',
            'two-factor.recovery-codes',
            'two-factor.regenerate-recovery-codes',
            'two-factor.secret-key',
        ], $names);
    }

    public function test_no_authenticated_route_of_any_kind_is_missing_the_gate_unless_it_is_on_the_allowlist(): void
    {
        // Not only `api/*` and Fortify: a route in routes/web.php or from another package with any
        // `auth` middleware would otherwise be reachable by a locked-out owner without a failing test
        // (security review L7). The allowlist: `GET api/user` and the Fortify routes pinned above.
        $allowed = ['logout', 'password.confirm.store', 'password.confirmation', 'two-factor.confirm', 'two-factor.disable',
            'two-factor.enable', 'two-factor.qr-code', 'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes',
            'two-factor.secret-key'];
        $authenticated = collect(RouteFacade::getRoutes()->getRoutes())->filter(
            fn (Route $route): bool => collect($route->gatherMiddleware())->contains(
                fn (mixed $m): bool => is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:')),
            ),
        );
        $this->assertGreaterThanOrEqual(25, $authenticated->count());

        foreach ($authenticated as $route) {
            $name = "{$route->methods()[0]} /{$route->uri()}";
            if ($route->uri() === 'api/user' || in_array($route->getName(), $allowed, true)) {
                $this->assertNotContains('two-factor.required', $route->gatherMiddleware(), $name);

                continue;
            }
            $this->assertContains('two-factor.required', $route->gatherMiddleware(), "{$name} is authenticated but not behind two-factor.required");
        }
    }

    public function test_a_locked_out_owner_can_set_2fa_up_and_is_then_let_in(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->withoutTwoFactor()->create();
        $this->actingAs($owner)->getJson('/api/tools')->assertForbidden();

        // The allowlist, in the order of a real setup.
        $this->getJson('/api/user')->assertOk()->assertJsonFragment(['two_factor_enabled' => false, 'two_factor_required' => true]);
        $this->getJson('/user/confirmed-password-status')->assertOk();
        $this->postJson('/user/confirm-password', ['password' => 'password'])->assertCreated();
        $this->postJson('/user/two-factor-authentication')->assertOk();
        $this->getJson('/user/two-factor-secret-key')->assertOk();
        $this->getJson('/user/two-factor-qr-code')->assertOk();
        $this->getJson('/user/two-factor-recovery-codes')->assertOk();
        $this->getJson('/api/tools')->assertForbidden(); // a secret alone does not unlock

        $this->postJson('/user/confirmed-two-factor-authentication', ['code' => $this->totp(0, $this->twoFactorSecretOf($owner))])->assertOk();

        $this->getJson('/api/tools')->assertOk();
    }

    public function test_logout_works_for_a_locked_out_user(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->withoutTwoFactor()->create();

        $this->actingAs($owner)->postJson('/logout')->assertNoContent();

        $this->assertGuest();
    }

    public function test_switching_to_all_locks_users_without_2fa_out_on_their_next_request_and_back_in_after_setup(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();
        $this->actingAs($qa)->getJson('/api/tools')->assertOk();

        $this->setTwoFactorPolicy(TwoFactorPolicy::All);

        $this->getJson('/api/tools')->assertForbidden()->assertExactJson(self::LOCKED);
        $this->assertAuthenticatedAs($qa); // not logged out

        $this->setTwoFactorPolicy(TwoFactorPolicy::Owner);
        $this->getJson('/api/tools')->assertOk();
    }

    public function test_a_guest_still_gets_401_not_the_2fa_message(): void
    {
        $this->getJson('/api/tools')->assertUnauthorized();
        $this->getJson('/api/admin/stats')->assertUnauthorized();
    }

    /**
     * @return Collection<int, Route>
     */
    private function apiRoutes()
    {
        return collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/'))
            ->values();
    }
}
