<?php

namespace Tests\Feature\Cache;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Tool;
use App\Models\User;
use App\Services\CacheInvalidator;
use App\Support\CacheKeys;
use Closure;
use Database\Seeders\CategorySeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ToolSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * Redis caching of the category counts and the status counts (Day 4, D8). Tests use the `array`
 * store; the behaviour is the same, only the backend differs.
 */
class ToolCachingTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->withRole(Role::Owner)->create();
        $this->member = User::factory()->withRole(Role::Backend)->create();
    }

    private function categories(?User $as = null): array
    {
        return $this->actingAs($as ?? $this->member)->getJson('/api/categories')->assertOk()->json();
    }

    /**
     * The cached count of one category. Looked up by id: `validToolPayload()` creates an extra
     * category of its own, so the position in the list is not stable (it is ordered by name).
     */
    private function countFor(Category $category): int
    {
        $row = collect($this->categories())->firstWhere('id', $category->id);

        return $row['tools_count'];
    }

    private function stats(): array
    {
        return $this->actingAs($this->owner)->getJson('/api/admin/stats')->assertOk()->json('tools');
    }

    /**
     * How many queries the callback ran against the tools or categories tables.
     */
    private function contentQueriesDuring(Closure $callback): int
    {
        $count = 0;
        DB::listen(function ($query) use (&$count): void {
            if (preg_match('/\b(categories|tools)\b/', $query->sql)) {
                $count++;
            }
        });

        $callback();

        return $count;
    }

    private function warmBothCaches(): void
    {
        $this->categories();
        $this->stats();
        $this->assertTrue(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertTrue(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
    }

    // --- hits ---------------------------------------------------------------------------------

    public function test_the_second_categories_request_makes_no_query_on_categories_or_tools(): void
    {
        Category::factory()->create();

        $first = $this->contentQueriesDuring(fn () => $this->categories());
        $second = $this->contentQueriesDuring(fn () => $this->categories());

        $this->assertGreaterThan(0, $first);
        $this->assertSame(0, $second);
    }

    public function test_the_second_stats_request_makes_no_query_on_tools(): void
    {
        Tool::factory()->count(2)->create();

        $first = $this->contentQueriesDuring(fn () => $this->stats());
        $second = $this->contentQueriesDuring(fn () => $this->stats());

        $this->assertGreaterThan(0, $first);
        $this->assertSame(0, $second);
    }

    public function test_the_cached_values_are_plain_arrays_never_models(): void
    {
        $this->warmBothCaches();

        $this->assertIsArray(Cache::get(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertIsArray(Cache::get(CacheKeys::TOOL_STATUS_COUNTS));
    }

    public function test_the_categories_are_the_same_for_every_role_and_a_cached_answer_does_not_depend_on_who_warmed_it(): void
    {
        $category = Category::factory()->create();
        $this->toolWithStatus(ToolStatus::Approved)->categories()->attach($category);
        $this->toolWithStatus(ToolStatus::Pending, $this->member)->categories()->attach($category);

        $warmedByOwner = $this->categories($this->owner);
        foreach (Role::cases() as $role) {
            $this->assertSame($warmedByOwner, $this->categories(User::factory()->withRole($role)->create()));
        }
        $this->assertSame(1, $warmedByOwner[0]['tools_count']);
    }

    public function test_the_cache_expires_after_an_hour_as_a_safety_net(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);
        $this->assertSame(1, $this->stats()['pending']);

        // A change that bypasses the application (no invalidation), e.g. a manual SQL fix.
        DB::table('tools')->where('id', $tool->id)->update(['status' => 'approved']);

        $this->travel(59)->minutes();
        $this->assertSame(1, $this->stats()['pending'], 'still served from the cache');

        $this->travel(2)->minutes();
        $this->assertSame(0, $this->stats()['pending']);
        $this->assertSame(1, $this->stats()['approved']);
    }

    // --- invalidation -------------------------------------------------------------------------

    public function test_creating_a_tool_updates_the_counts(): void
    {
        $category = Category::factory()->create();
        $this->warmBothCaches();

        $this->postTool($this->owner, $this->validToolPayload(['category_ids' => [$category->id]]))->assertCreated();

        $this->assertSame(1, $this->countFor($category));
        $this->assertSame(['pending' => 0, 'approved' => 1, 'rejected' => 0], $this->stats());
    }

    public function test_a_members_new_tool_shows_up_as_pending_in_the_stats_but_not_in_the_category_count(): void
    {
        $category = Category::factory()->create();
        $this->warmBothCaches();

        $this->postTool($this->member, $this->validToolPayload(['category_ids' => [$category->id]]))->assertCreated();

        $this->assertSame(0, $this->countFor($category));
        $this->assertSame(1, $this->stats()['pending']);
    }

    public function test_a_real_update_by_a_member_sends_the_tool_back_and_updates_both_caches(): void
    {
        $category = Category::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $this->member);
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->categories()->attach($category);
        $this->warmBothCaches();

        $this->putTool($this->member, $tool, [...$this->unchangedPayload($tool), 'name' => 'Edited'])->assertOk();

        $this->assertSame(0, $this->categories()[0]['tools_count']);
        $this->assertSame(['pending' => 1, 'approved' => 0, 'rejected' => 0], $this->stats());
    }

    public function test_an_untouched_update_keeps_the_cache(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Approved, $this->member);
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->categories()->attach(Category::factory()->create());
        $this->warmBothCaches();

        $this->putTool($this->member, $tool, $this->unchangedPayload($tool))->assertOk();

        $this->assertTrue(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertTrue(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
    }

    public function test_deleting_a_tool_updates_the_counts(): void
    {
        $category = Category::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $this->member);
        $tool->categories()->attach($category);
        $this->warmBothCaches();
        $this->assertSame(1, $this->categories()[0]['tools_count']);

        $this->actingAs($this->member)->deleteJson("/api/tools/{$tool->id}")->assertNoContent();

        $this->assertSame(0, $this->categories()[0]['tools_count']);
        $this->assertSame(0, $this->stats()['approved']);
    }

    public function test_approving_updates_both_caches(): void
    {
        $category = Category::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending, $this->member);
        $tool->categories()->attach($category);
        $this->warmBothCaches();
        $this->assertSame(0, $this->categories()[0]['tools_count']);

        $this->approveTool($this->owner, $tool)->assertOk();

        $this->assertSame(1, $this->categories()[0]['tools_count']);
        $this->assertSame(['pending' => 0, 'approved' => 1, 'rejected' => 0], $this->stats());
    }

    public function test_rejecting_updates_both_caches(): void
    {
        $category = Category::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $this->member);
        $tool->categories()->attach($category);
        $this->warmBothCaches();
        $this->assertSame(1, $this->categories()[0]['tools_count']);

        $this->rejectTool($this->owner, $tool, ['reason' => 'Сваляне.'])->assertOk();

        $this->assertSame(0, $this->categories()[0]['tools_count']);
        $this->assertSame(['pending' => 0, 'approved' => 0, 'rejected' => 1], $this->stats());
    }

    public function test_a_refused_review_keeps_the_cache(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Approved);
        $this->warmBothCaches();

        $this->approveTool($this->owner, $tool)->assertUnprocessable();

        $this->assertTrue(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
    }

    public function test_creating_a_category_updates_the_list(): void
    {
        $this->warmBothCaches();
        $this->assertCount(0, $this->categories());

        $this->actingAs($this->member)->postJson('/api/categories', ['name' => 'Brand New'])->assertCreated();

        $this->assertSame(['Brand New'], array_column($this->categories(), 'name'));
    }

    public function test_a_category_change_does_not_throw_away_the_status_counts(): void
    {
        $this->warmBothCaches();

        $this->actingAs($this->member)->postJson('/api/categories', ['name' => 'Another'])->assertCreated();

        $this->assertFalse(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertTrue(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
    }

    // --- rollback and commit ordering ---------------------------------------------------------

    public function test_a_rolled_back_review_leaves_the_cache_alone(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);
        $this->warmBothCaches();
        AuditLog::creating(function (): void {
            throw new RuntimeException('Simulated audit failure.');
        });

        $this->approveTool($this->owner, $tool)->assertStatus(500);

        $this->assertTrue(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertTrue(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
        $this->assertSame(1, $this->stats()['pending']);
    }

    public function test_a_rolled_back_create_update_and_delete_leave_the_cache_alone(): void
    {
        $author = User::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $author);
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->categories()->attach(Category::factory()->create());
        $this->warmBothCaches();
        AuditLog::creating(function (): void {
            throw new RuntimeException('Simulated audit failure.');
        });

        $this->postTool($author, $this->validToolPayload())->assertStatus(500);
        $this->putTool($author, $tool, [...$this->unchangedPayload($tool), 'name' => 'After'])->assertStatus(500);
        $this->actingAs($author)->deleteJson("/api/tools/{$tool->id}")->assertStatus(500);

        $this->assertTrue(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertTrue(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
    }

    public function test_the_keys_are_forgotten_only_after_the_commit(): void
    {
        $this->warmBothCaches();
        $invalidator = app(CacheInvalidator::class);

        DB::transaction(function () use ($invalidator): void {
            $invalidator->forgetToolCaches();

            // A reader here would still see the old rows, so it must not be able to re-cache them
            // *after* a forget: the forget has not happened yet.
            $this->assertTrue(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
            $this->assertTrue(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
        });

        $this->assertFalse(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertFalse(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
    }

    public function test_a_rolled_back_transaction_forgets_nothing(): void
    {
        $this->warmBothCaches();
        $invalidator = app(CacheInvalidator::class);

        try {
            DB::transaction(function () use ($invalidator): void {
                $invalidator->forgetToolCaches();

                throw new RuntimeException('Roll back.');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertTrue(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertTrue(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
    }

    public function test_outside_a_transaction_the_keys_are_forgotten_at_once(): void
    {
        $this->warmBothCaches();

        app(CacheInvalidator::class)->forgetCategoryCaches();

        $this->assertFalse(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertTrue(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
    }

    // --- seeders ------------------------------------------------------------------------------

    public function test_seeding_drops_the_cached_counts(): void
    {
        $this->warmBothCaches();

        $this->seed(CategorySeeder::class);
        $this->assertFalse(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));

        $this->warmBothCaches();
        $this->seed(DatabaseSeeder::class);

        $this->assertFalse(Cache::has(CacheKeys::CATEGORIES_WITH_COUNTS));
        $this->assertFalse(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
        $this->assertSame(['pending' => 3, 'approved' => 8, 'rejected' => 2], $this->stats());
    }

    public function test_running_only_the_tool_seeder_also_drops_the_cached_counts(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->warmBothCaches();
        Tool::where('name', 'Perplexity')->firstOrFail()->forceFill(['status' => ToolStatus::Approved])->save();

        $this->seed(ToolSeeder::class);

        $this->assertFalse(Cache::has(CacheKeys::TOOL_STATUS_COUNTS));
        $this->assertSame(3, $this->stats()['pending']);
    }
}
