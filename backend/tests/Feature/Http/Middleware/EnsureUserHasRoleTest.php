<?php

namespace Tests\Feature\Http\Middleware;

use App\Enums\Role;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvidesRoles;
use Tests\TestCase;

/**
 * The `role:` route middleware (Day 4, D6). Probe routes are registered per test.
 */
class EnsureUserHasRoleTest extends TestCase
{
    use LazilyRefreshDatabase;
    use ProvidesRoles;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'role:owner'])->get('/api/_role-probe/owner', fn (): string => 'ok');
        Route::middleware(['api', 'auth:sanctum', 'role:qa,pm'])->get('/api/_role-probe/qa-or-pm', fn (): string => 'ok');
        Route::middleware(['api', 'auth:sanctum', 'role:owner'])->get('/api/_role-probe/tool/{tool}', fn (Tool $tool): int => $tool->id);
        Route::middleware(['api', 'auth:sanctum', 'role:superuser'])->get('/api/_role-probe/typo', fn (): string => 'ok');
        Route::middleware(['api', 'role:owner'])->get('/api/_role-probe/no-auth', fn (): string => 'ok');
    }

    public function test_the_listed_role_passes(): void
    {
        $this->actingAs(User::factory()->withRole(Role::Owner)->create())
            ->getJson('/api/_role-probe/owner')
            ->assertOk();
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_any_other_role_gets_403(Role $role): void
    {
        $this->actingAs(User::factory()->withRole($role)->create())
            ->getJson('/api/_role-probe/owner')
            ->assertForbidden();
    }

    public function test_the_403_has_a_bulgarian_message_like_the_other_error_responses(): void
    {
        $this->actingAs(User::factory()->withRole(Role::Qa)->create())
            ->getJson('/api/_role-probe/owner')
            ->assertForbidden()
            ->assertJsonPath('message', 'Нямате достъп до тази част от приложението.'); // not exact: debug mode adds trace keys
    }

    public function test_a_guest_gets_401(): void
    {
        $this->getJson('/api/_role-probe/owner')->assertUnauthorized();
    }

    public function test_a_comma_list_lets_in_every_listed_role_and_no_other(): void
    {
        foreach ([Role::Qa, Role::Pm] as $allowed) {
            $this->actingAs(User::factory()->withRole($allowed)->create())
                ->getJson('/api/_role-probe/qa-or-pm')
                ->assertOk();
        }

        foreach ([Role::Owner, Role::Backend, Role::Frontend, Role::Designer] as $denied) {
            $this->actingAs(User::factory()->withRole($denied)->create())
                ->getJson('/api/_role-probe/qa-or-pm')
                ->assertForbidden();
        }
    }

    public function test_the_gate_runs_before_route_model_binding(): void
    {
        $hidden = Tool::factory()->pending()->create();
        $nonOwner = User::factory()->withRole(Role::Qa)->create();

        // A hidden tool and a missing id must look the same to someone who may not use the route.
        $this->actingAs($nonOwner)->getJson("/api/_role-probe/tool/{$hidden->id}")->assertForbidden();
        $this->actingAs($nonOwner)->getJson('/api/_role-probe/tool/999999')->assertForbidden();
        $this->actingAs(User::factory()->withRole(Role::Owner)->create())
            ->getJson("/api/_role-probe/tool/{$hidden->id}")
            ->assertOk();
    }

    public function test_an_unknown_role_name_in_a_route_fails_loudly_instead_of_denying_quietly(): void
    {
        $this->withoutExceptionHandling();

        $this->expectException(\ValueError::class);

        $this->actingAs(User::factory()->withRole(Role::Owner)->create())->getJson('/api/_role-probe/typo');
    }

    public function test_a_route_without_authentication_answers_401_not_500(): void
    {
        $this->getJson('/api/_role-probe/no-auth')->assertUnauthorized();
    }
}
