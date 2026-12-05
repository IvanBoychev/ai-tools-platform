<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\AuditLog;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route as RouteFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * Every `/api/admin/*` route is owner only (Day 4, D6): guests get 401, every other role gets 403.
 */
class AdminAccessTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{string, string, array<string, mixed>}>
     */
    public static function adminEndpoints(): array
    {
        return [
            'list tools' => ['GET', '/api/admin/tools', []],
            'approve' => ['POST', '/api/admin/tools/{tool}/approve', []],
            'reject' => ['POST', '/api/admin/tools/{tool}/reject', ['reason' => 'Не става.']],
            'stats' => ['GET', '/api/admin/stats', []],
            'audit logs' => ['GET', '/api/admin/audit-logs', []],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('adminEndpoints')]
    public function test_a_guest_gets_401(string $method, string $uri, array $body): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);

        $this->json($method, str_replace('{tool}', (string) $tool->id, $uri), $body)->assertUnauthorized();

        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('adminEndpoints')]
    public function test_every_other_role_gets_403_and_nothing_changes(string $method, string $uri, array $body): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);

        foreach (self::nonOwnerRoles() as [$role]) {
            $this->actingAs(User::factory()->withRole($role)->create())
                ->json($method, str_replace('{tool}', (string) $tool->id, $uri), $body)
                ->assertForbidden();
        }

        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('adminEndpoints')]
    public function test_the_owner_gets_through(string $method, string $uri, array $body): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);
        if (str_contains($uri, '{tool}')) {
            $body['updated_at'] = $tool->fresh()->updated_at->toJSON(); // the version the owner saw
        }

        $response = $this->actingAs(User::factory()->withRole(Role::Owner)->create())
            ->json($method, str_replace('{tool}', (string) $tool->id, $uri), $body);

        $response->assertSuccessful();
    }

    public function test_a_non_owner_cannot_tell_a_hidden_or_missing_tool_from_a_visible_one(): void
    {
        $hidden = $this->toolWithStatus(ToolStatus::Pending);
        $visible = $this->toolWithStatus(ToolStatus::Approved);
        $author = $hidden->creator;

        foreach (['approve', 'reject'] as $action) {
            foreach ([$hidden->id, $visible->id, 999999] as $id) {
                $this->actingAs($author)
                    ->postJson("/api/admin/tools/{$id}/{$action}", ['reason' => 'x'])
                    ->assertForbidden();
            }
        }
    }

    public function test_every_admin_route_has_the_auth_and_the_owner_gate(): void
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/admin'));

        $this->assertGreaterThanOrEqual(5, $routes->count());
        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth:sanctum', $middleware, $route->uri());
            $this->assertContains('role:owner', $middleware, $route->uri());
        }
    }

    public function test_a_rejected_request_leaves_no_cache_entry_or_audit_row(): void
    {
        $this->actingAs(User::factory()->withRole(Role::Qa)->create())->getJson('/api/admin/stats')->assertForbidden();

        $this->assertFalse(Cache::has('tools:status-counts'));
        $this->assertSame(0, AuditLog::count());
        $this->assertSame(0, Tool::count());
    }
}
