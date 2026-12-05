<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * Who sees which tool (Day 4, D5): the owner sees all, everyone else sees approved tools and
 * their own. A hidden tool is a 404 everywhere, so its existence does not leak.
 */
class ToolVisibilityTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    /**
     * Every non-owner role looking at a pending or a rejected tool of someone else.
     *
     * @return array<string, array{Role, ToolStatus}>
     */
    public static function hiddenFromEachNonOwnerRole(): array
    {
        $cases = [];

        foreach (self::nonOwnerRoles() as $roleName => [$role]) {
            foreach ([ToolStatus::Pending, ToolStatus::Rejected] as $status) {
                $cases["{$roleName} and a {$status->value} tool"] = [$role, $status];
            }
        }

        return $cases;
    }

    /**
     * Every non-owner role as the author of a tool in every status.
     *
     * @return array<string, array{Role, ToolStatus}>
     */
    public static function authorsOfEachStatus(): array
    {
        $cases = [];

        foreach (self::nonOwnerRoles() as $roleName => [$role]) {
            foreach (ToolStatus::cases() as $status) {
                $cases["{$roleName} author of a {$status->value} tool"] = [$role, $status];
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{ToolStatus}>
     */
    public static function everyStatus(): array
    {
        return array_combine(
            array_map(fn (ToolStatus $status): string => $status->value, ToolStatus::cases()),
            array_map(fn (ToolStatus $status): array => [$status], ToolStatus::cases()),
        );
    }

    /**
     * Ids in the list for the given filters.
     *
     * @param  array<string, mixed>  $query
     * @return list<int>
     */
    private function listedIds(User $user, array $query = []): array
    {
        $response = $this->actingAs($user)->getJson('/api/tools?'.http_build_query($query));

        $response->assertOk();

        return array_map('intval', array_column($response->json('data'), 'id'));
    }

    private function recommendFor(Tool $tool, Role $role): void
    {
        $tool->roles()->create(['role' => $role]);
    }

    #[DataProvider('hiddenFromEachNonOwnerRole')]
    public function test_a_hidden_tool_is_a_404_to_someone_else_on_show_update_and_delete(Role $role, ToolStatus $status): void
    {
        $viewer = User::factory()->withRole($role)->create();
        $tool = $this->toolWithStatus($status, attributes: ['name' => 'Original']);

        $this->actingAs($viewer)->getJson("/api/tools/{$tool->id}")->assertNotFound();
        $this->putTool($viewer, $tool, $this->validToolPayload(['name' => 'Hijacked']))->assertNotFound();
        $this->actingAs($viewer)->deleteJson("/api/tools/{$tool->id}")->assertNotFound();

        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'Original', 'status' => $status->value]);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    #[DataProvider('hiddenFromEachNonOwnerRole')]
    public function test_a_hidden_tool_is_missing_from_the_list_search_filters_and_mine(Role $role, ToolStatus $status): void
    {
        $viewer = User::factory()->withRole($role)->create();
        $category = Category::factory()->create(['slug' => 'code']);
        $tag = Tag::factory()->create(['slug' => 'llm']);
        $hidden = $this->toolWithStatus($status, attributes: ['name' => 'Secret Tool']);
        $this->recommendFor($hidden, Role::Backend);
        $hidden->categories()->attach($category);
        $hidden->tags()->attach($tag);
        $public = $this->toolWithStatus(ToolStatus::Approved, attributes: ['name' => 'Public Tool']);
        $this->recommendFor($public, Role::Backend);
        $public->categories()->attach($category);
        $public->tags()->attach($tag);

        $queries = [
            'no filter' => [],
            'search' => ['search' => 'Tool'],
            'role (the dashboard)' => ['role' => 'backend'],
            'category' => ['category' => 'code'],
            'tag' => ['tag' => 'llm'],
            'all filters together' => ['search' => 'Tool', 'role' => 'backend', 'category' => 'code', 'tag' => 'llm'],
        ];

        foreach ($queries as $label => $query) {
            $this->assertSame([$public->id], $this->listedIds($viewer, $query), "Filter: {$label}");
        }
        $this->assertSame([], $this->listedIds($viewer, ['mine' => 1]));
    }

    #[DataProvider('authorsOfEachStatus')]
    public function test_the_author_sees_their_own_tool_in_every_status(Role $role, ToolStatus $status): void
    {
        $author = User::factory()->withRole($role)->create();
        $mine = $this->toolWithStatus($status, $author, ['name' => 'Mine']);
        $this->recommendFor($mine, Role::Backend);
        $theirs = $this->toolWithStatus(ToolStatus::Approved, attributes: ['name' => 'Theirs']);
        $this->recommendFor($theirs, Role::Backend);

        $this->actingAs($author)->getJson("/api/tools/{$mine->id}")->assertOk()->assertJsonPath('name', 'Mine');
        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], $this->listedIds($author));
        $this->assertSame([$mine->id], $this->listedIds($author, ['search' => 'Mine']));
        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], $this->listedIds($author, ['role' => 'backend']));
        // `mine` is the author's own tools only, never someone else's approved ones.
        $this->assertSame([$mine->id], $this->listedIds($author, ['mine' => 1]));
    }

    public function test_the_owner_sees_every_status(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tools = array_map(fn (ToolStatus $status): Tool => $this->toolWithStatus($status), ToolStatus::cases());

        $this->assertEqualsCanonicalizing(array_column($tools, 'id'), $this->listedIds($owner));
        foreach ($tools as $tool) {
            $this->actingAs($owner)->getJson("/api/tools/{$tool->id}")->assertOk();
        }
    }

    public function test_a_hidden_tool_gives_the_same_404_as_a_missing_one(): void
    {
        $viewer = User::factory()->create();
        $hidden = $this->toolWithStatus(ToolStatus::Pending);
        $missingId = $hidden->id + 1000;

        $hiddenResponse = $this->actingAs($viewer)->getJson("/api/tools/{$hidden->id}");
        $missingResponse = $this->actingAs($viewer)->getJson("/api/tools/{$missingId}");

        $hiddenResponse->assertNotFound();
        $missingResponse->assertNotFound();
        // Only the id the client sent itself may differ.
        $this->assertSame(
            str_replace((string) $missingId, '#', (string) $missingResponse->json('message')),
            str_replace((string) $hidden->id, '#', (string) $hiddenResponse->json('message')),
        );
        $this->assertSame(array_keys($missingResponse->json()), array_keys($hiddenResponse->json()));
    }

    public function test_category_counts_include_approved_tools_only_and_are_the_same_for_everyone(): void
    {
        $category = Category::factory()->create();
        $author = User::factory()->withRole(Role::Backend)->create();
        foreach ([ToolStatus::Approved, ToolStatus::Approved, ToolStatus::Pending, ToolStatus::Rejected] as $status) {
            $this->toolWithStatus($status, $author)->categories()->attach($category);
        }

        foreach ([User::factory()->withRole(Role::Owner)->create(), $author, User::factory()->withRole(Role::Qa)->create()] as $viewer) {
            $response = $this->actingAs($viewer)->getJson('/api/categories');

            $response->assertOk();
            $response->assertJsonPath('0.tools_count', 2);
        }
    }

    public function test_the_tags_list_leaves_out_tags_found_only_on_hidden_tools(): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        $public = Tag::factory()->create(['name' => 'public', 'slug' => 'public']);
        $mixed = Tag::factory()->create(['name' => 'mixed', 'slug' => 'mixed']);
        $pendingOnly = Tag::factory()->create(['name' => 'pending-only', 'slug' => 'pending-only']);
        $rejectedOnly = Tag::factory()->create(['name' => 'rejected-only', 'slug' => 'rejected-only']);
        $this->toolWithStatus(ToolStatus::Approved)->tags()->attach([$public->id, $mixed->id]);
        $this->toolWithStatus(ToolStatus::Pending, $author)->tags()->attach([$mixed->id, $pendingOnly->id]);
        $this->toolWithStatus(ToolStatus::Rejected, $author)->tags()->attach([$rejectedOnly->id]);
        $names = fn (User $user): array => array_column($this->actingAs($user)->getJson('/api/tags')->assertOk()->json(), 'name');

        $this->assertSame(['mixed', 'public'], $names(User::factory()->withRole(Role::Qa)->create()));
        $this->assertSame(['mixed', 'pending-only', 'public', 'rejected-only'], $names($author));
        $this->assertSame(['mixed', 'pending-only', 'public', 'rejected-only'], $names(User::factory()->withRole(Role::Owner)->create()));
    }

    public function test_review_details_are_only_in_the_resources_of_the_author_and_the_owner(): void
    {
        $author = User::factory()->withRole(Role::Designer)->create();
        $owner = User::factory()->withRole(Role::Owner)->create();
        $other = User::factory()->withRole(Role::Qa)->create();
        $rejected = $this->toolWithStatus(ToolStatus::Rejected, $author);
        $rejected->update(['name' => 'RejectedOne']);
        $approved = $this->toolWithStatus(ToolStatus::Approved, $author);

        foreach ([$author, $owner] as $viewer) {
            $detail = $this->actingAs($viewer)->getJson("/api/tools/{$rejected->id}");
            $detail->assertOk();
            $detail->assertJsonPath('status', ['value' => 'rejected', 'label' => 'Отказан']);
            $detail->assertJsonPath('rejection_reason', $rejected->rejection_reason);
            $this->assertNotNull($detail->json('reviewed_at'));

            $list = $this->actingAs($viewer)->getJson('/api/tools?search=RejectedOne');
            $list->assertJsonPath('data.0.status.value', 'rejected');
            $list->assertJsonPath('data.0.rejection_reason', $rejected->rejection_reason);
        }

        // Someone else can only see the approved tool, and gets none of the review keys.
        $detail = $this->actingAs($other)->getJson("/api/tools/{$approved->id}");
        $detail->assertOk();
        $list = $this->actingAs($other)->getJson('/api/tools');
        foreach ([$detail, $list] as $response) {
            $prefix = $response === $detail ? '' : 'data.0.';
            $response->assertJsonMissingPath("{$prefix}status");
            $response->assertJsonMissingPath("{$prefix}rejection_reason");
            $response->assertJsonMissingPath("{$prefix}reviewed_at");
        }
        $list->assertJsonCount(1, 'data');
    }

    #[DataProvider('everyStatus')]
    public function test_a_guest_gets_401_and_never_500_on_show_update_and_delete(ToolStatus $status): void
    {
        $tool = $this->toolWithStatus($status, attributes: ['name' => 'Untouched']);

        $this->getJson("/api/tools/{$tool->id}")->assertUnauthorized();
        $this->post("/api/tools/{$tool->id}", ['_method' => 'PUT', ...$this->validToolPayload()], ['Accept' => 'application/json'])->assertUnauthorized();
        $this->deleteJson("/api/tools/{$tool->id}")->assertUnauthorized();

        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'Untouched']);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_binding_answers_401_when_a_route_has_no_auth_middleware(): void
    {
        // Defence in depth: `auth:sanctum` normally runs before the binding. If a route is ever
        // added without it, a guest must get a 401 from the binding, not a 500 from a null user.
        Route::middleware('api')->get('/api/_binding-probe/{tool}', fn (Tool $tool): int => $tool->id);
        $tool = $this->toolWithStatus(ToolStatus::Approved);

        $this->getJson("/api/_binding-probe/{$tool->id}")->assertUnauthorized();
    }

    #[DataProvider('everyStatus')]
    public function test_the_visible_to_scope_and_the_loaded_model_check_agree(ToolStatus $status): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        $tool = $this->toolWithStatus($status, $author);
        $viewers = [
            'author' => $author,
            'owner' => User::factory()->withRole(Role::Owner)->create(),
            'someone else' => User::factory()->withRole(Role::Pm)->create(),
        ];

        foreach ($viewers as $label => $viewer) {
            $this->assertSame(
                Tool::query()->visibleTo($viewer)->whereKey($tool->id)->exists(),
                $tool->isVisibleTo($viewer),
                "{$label} and a {$status->value} tool",
            );
        }
    }
}
