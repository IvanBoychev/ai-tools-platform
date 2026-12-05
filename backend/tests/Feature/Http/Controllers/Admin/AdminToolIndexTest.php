<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\Category;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

class AdminToolIndexTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->withRole(Role::Owner)->create();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function listedNames(array $query = []): array
    {
        $response = $this->actingAs($this->owner)->getJson('/api/admin/tools?'.http_build_query($query));

        $response->assertOk();

        return $response->json('data.*.name');
    }

    public function test_it_lists_tools_in_every_status_including_other_peoples_hidden_ones(): void
    {
        $this->toolWithStatus(ToolStatus::Approved, null, ['name' => 'A approved']);
        $this->toolWithStatus(ToolStatus::Pending, null, ['name' => 'B pending']);
        $this->toolWithStatus(ToolStatus::Rejected, null, ['name' => 'C rejected']);

        $this->assertEqualsCanonicalizing(['A approved', 'B pending', 'C rejected'], $this->listedNames());
    }

    public function test_a_row_has_exactly_the_whitelisted_keys_and_no_private_data(): void
    {
        $author = User::factory()->withRole(Role::Backend)->create(['email' => 'secret.author@example.test']);
        $category = Category::factory()->create();
        $tool = $this->makeTool(['name' => 'Row', 'user_id' => $author->id, 'status' => ToolStatus::Pending], [$category], [Role::Qa]);

        $response = $this->actingAs($this->owner)->getJson('/api/admin/tools');

        $response->assertOk();
        $row = $response->json('data.0');
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'url', 'status', 'rejection_reason', 'reviewed_at', 'reviewer', 'creator', 'categories', 'created_at', 'updated_at'],
            array_keys($row),
        );
        $this->assertSame($tool->id, $row['id']);
        $this->assertSame(['value' => 'pending', 'label' => 'Чака одобрение'], $row['status']);
        $this->assertSame(['id' => $author->id, 'name' => $author->name, 'role' => ['value' => 'backend', 'label' => 'Backend']], $row['creator']);
        $this->assertNull($row['reviewer']);
        $this->assertSame($category->id, $row['categories'][0]['id']);
        $this->assertStringNotContainsString('secret.author', $response->getContent());
    }

    public function test_a_tool_without_a_creator_has_a_null_creator(): void
    {
        Tool::factory()->withoutCreator()->create();

        $this->actingAs($this->owner)->getJson('/api/admin/tools')->assertOk()->assertJsonPath('data.0.creator', null);
    }

    public function test_the_status_filter(): void
    {
        $this->toolWithStatus(ToolStatus::Approved, null, ['name' => 'A']);
        $this->toolWithStatus(ToolStatus::Pending, null, ['name' => 'B']);
        $this->toolWithStatus(ToolStatus::Rejected, null, ['name' => 'C']);

        $this->assertSame(['B'], $this->listedNames(['status' => 'pending']));
        $this->assertSame(['C'], $this->listedNames(['status' => 'rejected']));
        $this->assertSame(['A'], $this->listedNames(['status' => 'approved']));
    }

    public function test_the_category_filter_uses_the_slug(): void
    {
        $code = Category::factory()->create(['slug' => 'code']);
        $design = Category::factory()->create(['slug' => 'design']);
        $this->makeTool(['name' => 'Coder'], [$code]);
        $this->makeTool(['name' => 'Drawer'], [$design]);
        $this->makeTool(['name' => 'Both'], [$code, $design]);

        $this->assertEqualsCanonicalizing(['Coder', 'Both'], $this->listedNames(['category' => 'code']));
        $this->assertSame([], $this->listedNames(['category' => 'unknown']));
    }

    public function test_the_role_filter_is_the_role_of_the_author_not_the_recommended_roles(): void
    {
        $qaAuthor = User::factory()->withRole(Role::Qa)->create();
        $pmAuthor = User::factory()->withRole(Role::Pm)->create();
        $this->makeTool(['name' => 'By QA', 'user_id' => $qaAuthor->id], [], [Role::Pm]);
        $this->makeTool(['name' => 'By PM', 'user_id' => $pmAuthor->id], [], [Role::Qa]);

        $this->assertSame(['By QA'], $this->listedNames(['role' => 'qa']));
        $this->assertSame(['By PM'], $this->listedNames(['role' => 'pm']));
        $this->assertSame([], $this->listedNames(['role' => 'designer']));
    }

    public function test_the_search_matches_names_and_treats_wildcards_literally(): void
    {
        Tool::factory()->create(['name' => 'Alpha Assistant']);
        Tool::factory()->create(['name' => '100% Real']);
        Tool::factory()->create(['name' => 'Under_score']);
        Tool::factory()->create(['name' => 'Plain']);

        $this->assertSame(['Alpha Assistant'], $this->listedNames(['q' => 'alpha']));
        $this->assertSame(['100% Real'], $this->listedNames(['q' => '%']));
        $this->assertSame(['Under_score'], $this->listedNames(['q' => '_']));
    }

    public function test_filters_combine_with_and(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();
        $code = Category::factory()->create(['slug' => 'code']);
        $this->makeTool(['name' => 'Match', 'user_id' => $qa->id, 'status' => ToolStatus::Pending], [$code]);
        $this->makeTool(['name' => 'Wrong status', 'user_id' => $qa->id, 'status' => ToolStatus::Approved], [$code]);
        $this->makeTool(['name' => 'Wrong role', 'status' => ToolStatus::Pending], [$code]);
        $this->makeTool(['name' => 'Wrong category', 'user_id' => $qa->id, 'status' => ToolStatus::Pending]);

        $this->assertSame(['Match'], $this->listedNames(['status' => 'pending', 'role' => 'qa', 'category' => 'code', 'q' => 'mat']));
    }

    public function test_the_most_recently_changed_tool_comes_first(): void
    {
        $old = Tool::factory()->create(['name' => 'Old']);
        $this->travel(1)->day();
        $middle = Tool::factory()->create(['name' => 'Middle']);
        $this->travel(1)->day();
        $new = Tool::factory()->create(['name' => 'New']);
        $this->travel(1)->day();
        $old->touch(); // an edit moves a tool to the top

        $this->assertSame(['Old', 'New', 'Middle'], $this->listedNames());
    }

    public function test_it_is_paginated_by_20_with_links_and_meta(): void
    {
        Tool::factory()->count(21)->create();

        $first = $this->actingAs($this->owner)->getJson('/api/admin/tools');
        $second = $this->actingAs($this->owner)->getJson('/api/admin/tools?page=2');

        $first->assertOk()->assertJsonCount(20, 'data')->assertJsonStructure(['data', 'links', 'meta']);
        $this->assertSame(21, $first->json('meta.total'));
        $second->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_filters_survive_in_the_pagination_links(): void
    {
        Tool::factory()->count(21)->pending()->create();

        $links = $this->actingAs($this->owner)->getJson('/api/admin/tools?status=pending')->json('links');

        $this->assertStringContainsString('status=pending', $links['next']);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidFilters(): array
    {
        return [
            'unknown status' => ['status', 'archived'],
            'unknown role' => ['role', 'wizard'],
            'search too long' => ['q', str_repeat('a', 121)],
            'page zero' => ['page', '0'],
            'page not a number' => ['page', 'abc'],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_give_a_422_for_that_field(string $field, mixed $value): void
    {
        $this->actingAs($this->owner)->getJson('/api/admin/tools?'.http_build_query([$field => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_validation_messages_are_in_bulgarian(): void
    {
        $this->actingAs($this->owner)->getJson('/api/admin/tools?status=archived')
            ->assertJsonPath('errors.status.0', 'Избраната стойност за „Статус“ е невалидна.');
    }

    public function test_it_does_not_run_a_query_per_row(): void
    {
        $author = User::factory()->create();
        Tool::factory()->count(10)->for($author, 'creator')->create();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->actingAs($this->owner)->getJson('/api/admin/tools')->assertOk();

        // session/user lookup + count + page + 3 eager loads; the exact number matters less than "not 10+".
        $this->assertLessThan(10, $queries);
    }
}
