<?php

namespace Tests\Feature\Database\Seeders;

use App\Enums\ToolStatus;
use App\Models\Tool;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ToolSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ToolSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function seededTools(): array
    {
        return [
            'ChatGPT' => ['ChatGPT'],
            'Claude' => ['Claude'],
            'GitHub Copilot' => ['GitHub Copilot'],
            'Cursor' => ['Cursor'],
            'Figma AI' => ['Figma AI'],
            'Midjourney' => ['Midjourney'],
            'Notion AI' => ['Notion AI'],
            'Testim' => ['Testim'],
            'Perplexity' => ['Perplexity'],
            'v0' => ['v0'],
            'Postbot' => ['Postbot'],
            'Tabnine' => ['Tabnine'],
            'Uizard' => ['Uizard'],
        ];
    }

    #[DataProvider('seededTools')]
    public function test_creates_the_tool_with_a_creator_categories_roles_and_tags_but_no_images(string $name): void
    {
        $this->seed(DatabaseSeeder::class);

        $tool = Tool::where('name', $name)->withCount(['categories', 'roles', 'tags', 'images'])->firstOrFail();

        $this->assertNotNull($tool->user_id);
        $this->assertGreaterThanOrEqual(1, $tool->categories_count);
        $this->assertGreaterThanOrEqual(1, $tool->roles_count);
        $this->assertGreaterThanOrEqual(1, $tool->tags_count);
        $this->assertLessThanOrEqual(10, $tool->tags_count);
        $this->assertSame(0, $tool->images_count);
    }

    public function test_creates_the_tools_with_valid_links_and_required_text(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('tools', 13);
        foreach (Tool::all() as $tool) {
            $this->assertStringStartsWith('https://', $tool->url);
            $this->assertTrue($tool->documentation_url === null || str_starts_with($tool->documentation_url, 'https://'));
            $this->assertNotSame('', $tool->description);
            $this->assertNotSame('', $tool->usage);
        }
    }

    public function test_running_the_full_seeder_twice_leaves_every_table_unchanged(): void
    {
        $this->seed(DatabaseSeeder::class);
        $before = $this->rowCounts();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($before, $this->rowCounts());
        $this->assertSame(13, $before['tools']);
        $this->assertSame(6, $before['categories']);
    }

    public function test_seeds_approved_pending_and_rejected_tools_from_different_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(
            ['approved' => 8, 'pending' => 3, 'rejected' => 2],
            Tool::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total) => (int) $total)->all(),
        );
        $pending = Tool::where('status', ToolStatus::Pending)->with('creator')->get();
        $this->assertCount(3, $pending->pluck('creator.role')->unique());
        $owner = User::where('email', 'ivan@admin.local')->firstOrFail();
        foreach (Tool::where('status', '!=', ToolStatus::Pending)->get() as $reviewed) {
            $this->assertSame($owner->id, $reviewed->reviewed_by);
            $this->assertNotNull($reviewed->reviewed_at);
        }
        foreach ($pending as $tool) {
            $this->assertNull($tool->reviewed_by);
            $this->assertNull($tool->reviewed_at);
        }
        foreach (Tool::where('status', ToolStatus::Rejected)->get() as $rejected) {
            $this->assertNotEmpty($rejected->rejection_reason);
        }
        $this->assertSame(0, Tool::where('status', '!=', ToolStatus::Rejected)->whereNotNull('rejection_reason')->count());
    }

    public function test_running_the_seeder_again_keeps_reviewed_at_and_restores_an_edited_status(): void
    {
        $this->seed(DatabaseSeeder::class);
        $approved = Tool::where('name', 'Claude')->firstOrFail();
        $reviewedAt = $approved->reviewed_at;
        $this->travel(1)->hour();
        $pending = Tool::where('name', 'Perplexity')->firstOrFail();
        $pending->forceFill(['status' => ToolStatus::Approved])->save(); // an owner approved it in dev

        $this->seed(ToolSeeder::class);

        $this->assertEquals($reviewedAt, $approved->fresh()->reviewed_at);
        $this->assertSame(ToolStatus::Pending, $pending->fresh()->status);
    }

    public function test_rerunning_restores_all_five_non_approved_tools_after_the_owner_reviewed_them(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'ivan@admin.local')->firstOrFail();
        $originalReasons = Tool::where('status', ToolStatus::Rejected)->pluck('rejection_reason', 'name')->all();

        // What a manual check of the admin API does: approve the pending tools, change the rejected ones.
        foreach (Tool::where('status', ToolStatus::Pending)->get() as $tool) {
            $tool->approveBy($owner);
            $tool->save();
        }
        $rejected = Tool::where('status', ToolStatus::Rejected)->orderBy('name')->get();
        $rejected[0]->approveBy($owner);
        $rejected[0]->save();
        $rejected[1]->rejectBy($owner, 'Друга причина.');
        $rejected[1]->save();
        $this->assertSame(13, Tool::where('status', ToolStatus::Approved)->count() + 1);

        $this->seed(ToolSeeder::class);

        $this->assertSame(
            ['approved' => 8, 'pending' => 3, 'rejected' => 2],
            Tool::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total) => (int) $total)->all(),
        );
        foreach (Tool::where('status', ToolStatus::Pending)->get() as $tool) {
            $this->assertNull($tool->reviewed_by);
            $this->assertNull($tool->reviewed_at);
            $this->assertNull($tool->rejection_reason);
        }
        $this->assertSame($originalReasons, Tool::where('status', ToolStatus::Rejected)->pluck('rejection_reason', 'name')->all());
        $this->assertSame(['Perplexity', 'Postbot', 'v0'], Tool::where('status', ToolStatus::Pending)->orderBy('name')->pluck('name')->all());
        $this->assertSame(['Tabnine', 'Uizard'], Tool::where('status', ToolStatus::Rejected)->orderBy('name')->pluck('name')->all());
    }

    public function test_rerunning_restores_an_edited_tool_with_its_relations(): void
    {
        $this->seed(DatabaseSeeder::class);
        $tool = Tool::where('name', 'Testim')->firstOrFail();
        $originalDescription = $tool->description;
        $tool->update(['description' => 'Changed']);
        $tool->categories()->detach();
        $tool->tags()->detach();
        $tool->roles()->delete();

        $this->seed(ToolSeeder::class);

        $tool->refresh();
        $this->assertSame($originalDescription, $tool->description);
        $this->assertSame(1, $tool->categories()->count());
        $this->assertSame(3, $tool->tags()->count());
        $this->assertSame(2, $tool->roles()->count());
        $this->assertSame(13, DB::table('tools')->count());
        $this->assertSame(36, DB::table('tool_roles')->count());
    }

    public function test_tools_get_no_creator_when_the_users_are_not_seeded(): void
    {
        $this->seed(CategorySeeder::class);

        $this->seed(ToolSeeder::class);

        $this->assertDatabaseCount('tools', 13);
        $this->assertSame(0, Tool::whereNotNull('user_id')->count());
    }

    public function test_fails_loudly_and_creates_nothing_when_categories_are_missing(): void
    {
        $this->seed(UserSeeder::class);
        $seeder = $this->app->make(ToolSeeder::class);

        $this->assertThrows(
            fn () => $seeder->run(),
            RuntimeException::class,
            'Category "Чат и писане" is missing. Run CategorySeeder first.',
        );
        $this->assertDatabaseCount('tools', 0);
        $this->assertDatabaseCount('tags', 0);
    }

    public function test_refuses_to_run_in_production_and_creates_no_tools(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $seeder = $this->app->make(ToolSeeder::class);

        // Call run() directly: `db:seed` asks for confirmation in production and, when
        // non-interactive, returns without running the seeder, so it would never throw.
        $this->assertThrows(
            fn () => $seeder->run(),
            RuntimeException::class,
            'ToolSeeder creates demo data and must not run in production.',
        );

        // Back to the testing environment: LazilyRefreshDatabase refuses to migrate in production.
        $this->app->detectEnvironment(fn () => 'testing');
        $this->assertDatabaseCount('tools', 0);
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];
        foreach (['users', 'tools', 'categories', 'tags', 'category_tool', 'tag_tool', 'tool_roles', 'tool_images'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
