<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

class ToolControllerIndexTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    /**
     * Three tools that overlap in every filter dimension.
     *
     * - Alpha Assistant: code,          backend,           llm
     * - Beta Builder:    design,        designer+backend,  llm+ui
     * - Gamma Alpha:     code+design,   qa,                ui
     *
     * @return array{Tool, Tool, Tool}
     */
    private function filterFixture(): array
    {
        $code = Category::factory()->create(['name' => 'Code', 'slug' => 'code']);
        $design = Category::factory()->create(['name' => 'Design', 'slug' => 'design']);
        $llm = Tag::factory()->create(['name' => 'llm', 'slug' => 'llm']);
        $ui = Tag::factory()->create(['name' => 'ui', 'slug' => 'ui']);

        return [
            $this->makeTool(['name' => 'Alpha Assistant'], [$code], [Role::Backend], [$llm]),
            $this->makeTool(['name' => 'Beta Builder'], [$design], [Role::Designer, Role::Backend], [$llm, $ui]),
            $this->makeTool(['name' => 'Gamma Alpha'], [$code, $design], [Role::Qa], [$ui]),
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function listedNames(array $query = []): array
    {
        $response = $this->actingAs($this->user)->getJson('/api/tools?'.http_build_query($query));

        $response->assertOk();

        return $response->json('data.*.name');
    }

    public function test_any_logged_in_role_can_list_tools(): void
    {
        Tool::factory()->create();

        foreach (Role::cases() as $role) {
            $user = User::factory()->withRole($role)->create();

            $this->actingAs($user)->getJson('/api/tools')->assertOk()->assertJsonCount(1, 'data');
        }
    }

    public function test_the_list_is_paginated_with_data_links_and_meta(): void
    {
        Tool::factory()->count(13)->create();

        $first = $this->actingAs($this->user)->getJson('/api/tools');
        $second = $this->actingAs($this->user)->getJson('/api/tools?page=2');

        $first->assertOk();
        $first->assertJsonStructure(['data', 'links', 'meta']);
        $first->assertJsonCount(12, 'data');
        $first->assertJsonPath('meta.total', 13);
        $first->assertJsonPath('meta.per_page', 12);
        $second->assertJsonCount(1, 'data');
    }

    public function test_the_newest_tool_comes_first(): void
    {
        $this->makeTool(['name' => 'Oldest', 'created_at' => now()->subDays(2)]);
        $this->makeTool(['name' => 'Newest', 'created_at' => now()]);
        $this->makeTool(['name' => 'Middle', 'created_at' => now()->subDay()]);

        $this->assertSame(['Newest', 'Middle', 'Oldest'], $this->listedNames());
    }

    public function test_tools_created_at_the_same_moment_come_in_a_stable_order_newest_id_first(): void
    {
        $this->freezeTime();
        $first = Tool::factory()->create();
        $second = Tool::factory()->create();
        $third = Tool::factory()->create();

        $response = $this->actingAs($this->user)->getJson('/api/tools');

        $this->assertSame([$third->id, $second->id, $first->id], $response->json('data.*.id'));
    }

    public function test_list_items_are_cards_without_usage_or_examples_and_roles_follow_enum_order(): void
    {
        $category = Category::factory()->create(['name' => 'Code', 'slug' => 'code']);
        $tool = $this->makeTool(['examples' => 'Hidden on cards'], [$category], [Role::Qa, Role::Backend]);

        $response = $this->actingAs($this->user)->getJson('/api/tools');

        $response->assertJsonStructure(['data' => [['id', 'name', 'description', 'categories', 'roles', 'created_at']]]);
        $response->assertJsonPath('data.0.id', $tool->id);
        $response->assertJsonPath('data.0.categories', [['id' => $category->id, 'name' => 'Code', 'slug' => 'code']]);
        $response->assertJsonPath('data.0.roles', [['value' => 'backend', 'label' => 'Backend'], ['value' => 'qa', 'label' => 'QA']]);
        foreach (['usage', 'examples', 'url', 'creator', 'tags', 'can', 'images'] as $field) {
            $response->assertJsonMissingPath("data.0.{$field}");
        }
    }

    public function test_without_filters_all_tools_are_listed(): void
    {
        $this->filterFixture();

        $this->assertEqualsCanonicalizing(['Alpha Assistant', 'Beta Builder', 'Gamma Alpha'], $this->listedNames());
    }

    public function test_search_filters_by_name_ignoring_letter_case(): void
    {
        $this->filterFixture();

        $this->assertEqualsCanonicalizing(['Alpha Assistant', 'Gamma Alpha'], $this->listedNames(['search' => 'aLPha']));
    }

    public function test_search_does_not_look_at_the_description(): void
    {
        $this->makeTool(['name' => 'Plain', 'description' => 'mentions banana']);

        $this->assertSame([], $this->listedNames(['search' => 'banana']));
    }

    public function test_role_filter(): void
    {
        $this->filterFixture();

        $this->assertEqualsCanonicalizing(['Alpha Assistant', 'Beta Builder'], $this->listedNames(['role' => 'backend']));
        $this->assertSame(['Gamma Alpha'], $this->listedNames(['role' => 'qa']));
    }

    public function test_category_filter_uses_the_slug(): void
    {
        $this->filterFixture();

        $this->assertEqualsCanonicalizing(['Alpha Assistant', 'Gamma Alpha'], $this->listedNames(['category' => 'code']));
        $this->assertEqualsCanonicalizing(['Beta Builder', 'Gamma Alpha'], $this->listedNames(['category' => 'design']));
    }

    public function test_tag_filter_uses_the_slug(): void
    {
        $this->filterFixture();

        $this->assertEqualsCanonicalizing(['Beta Builder', 'Gamma Alpha'], $this->listedNames(['tag' => 'ui']));
        $this->assertEqualsCanonicalizing(['Alpha Assistant', 'Beta Builder'], $this->listedNames(['tag' => 'llm']));
    }

    public function test_an_unknown_category_or_tag_gives_an_empty_list(): void
    {
        $this->filterFixture();

        $this->assertSame([], $this->listedNames(['category' => 'nope']));
        $this->assertSame([], $this->listedNames(['tag' => 'nope']));
    }

    public function test_filters_combine_with_and(): void
    {
        $this->filterFixture();

        // Only Gamma Alpha satisfies all four at once.
        $all = $this->listedNames(['search' => 'alpha', 'role' => 'qa', 'category' => 'design', 'tag' => 'ui']);
        // "alpha" matches two tools, but only Alpha Assistant is also a backend tool.
        $searchAndRole = $this->listedNames(['search' => 'alpha', 'role' => 'backend']);
        // Two filters that no tool satisfies together.
        $none = $this->listedNames(['role' => 'qa', 'tag' => 'llm']);

        $this->assertSame(['Gamma Alpha'], $all);
        $this->assertSame(['Alpha Assistant'], $searchAndRole);
        $this->assertSame([], $none);
    }

    public function test_like_wildcards_in_the_search_are_matched_literally(): void
    {
        foreach (['100% Faster', '1000 Faster', 'my_tool', 'myXtool', 'wow!', 'wowx', 'back\\slash', 'backXslash'] as $name) {
            Tool::factory()->create(['name' => $name]);
        }

        $this->assertSame(['100% Faster'], $this->listedNames(['search' => '100%']));
        $this->assertSame(['100% Faster'], $this->listedNames(['search' => '%']));
        $this->assertSame(['my_tool'], $this->listedNames(['search' => 'my_tool']));
        $this->assertSame(['my_tool'], $this->listedNames(['search' => '_']));
        $this->assertSame(['wow!'], $this->listedNames(['search' => 'wow!']));
        $this->assertSame(['wow!'], $this->listedNames(['search' => '!']));
        $this->assertSame(['back\\slash'], $this->listedNames(['search' => 'back\\slash']));
    }

    public function test_pagination_links_keep_the_filters(): void
    {
        Tool::factory()->count(13)->sequence(fn ($sequence) => ['name' => "Bulk tool {$sequence->index}"])->create();
        Tool::factory()->create(['name' => 'Other']);

        $response = $this->actingAs($this->user)->getJson('/api/tools?search=Bulk');

        $response->assertJsonPath('meta.total', 13);
        $this->assertStringContainsString('search=Bulk', $response->json('links.next'));
    }

    public function test_mine_lists_only_the_tools_the_current_user_created(): void
    {
        $other = User::factory()->create();
        $own = Tool::factory()->for($this->user, 'creator')->create(['name' => 'Own tool']);
        Tool::factory()->for($other, 'creator')->create(['name' => 'Someone else']);
        Tool::factory()->withoutCreator()->create(['name' => 'Orphan']);

        $this->assertSame(['Own tool'], $this->listedNames(['mine' => 1]));

        $response = $this->actingAs($this->user)->getJson('/api/tools?mine=1');
        $this->assertSame([$own->id], $response->json('data.*.id'));
        $response->assertJsonPath('meta.total', 1);
    }

    public function test_mine_zero_or_absent_has_no_effect(): void
    {
        Tool::factory()->for($this->user, 'creator')->create(['name' => 'Own tool']);
        Tool::factory()->create(['name' => 'Someone else']);

        $all = ['Own tool', 'Someone else'];

        $this->assertEqualsCanonicalizing($all, $this->listedNames());
        $this->assertEqualsCanonicalizing($all, $this->listedNames(['mine' => 0]));
    }

    public function test_mine_combines_with_the_other_filters_using_and(): void
    {
        $code = Category::factory()->create(['name' => 'Code', 'slug' => 'code']);
        $design = Category::factory()->create(['name' => 'Design', 'slug' => 'design']);
        $other = User::factory()->create();

        $this->makeTool(['name' => 'Alpha mine code', 'user_id' => $this->user->id], [$code]);
        $this->makeTool(['name' => 'Alpha mine design', 'user_id' => $this->user->id], [$design]);
        $this->makeTool(['name' => 'Beta mine code', 'user_id' => $this->user->id], [$code]);
        $this->makeTool(['name' => 'Alpha theirs code', 'user_id' => $other->id], [$code]);

        $this->assertEqualsCanonicalizing(
            ['Alpha mine code', 'Alpha mine design'],
            $this->listedNames(['mine' => 1, 'search' => 'alpha']),
        );
        $this->assertEqualsCanonicalizing(
            ['Alpha mine code', 'Beta mine code'],
            $this->listedNames(['mine' => 1, 'category' => 'code']),
        );
        $this->assertSame(
            ['Alpha mine code'],
            $this->listedNames(['mine' => 1, 'search' => 'alpha', 'category' => 'code']),
        );
    }

    public function test_pagination_links_keep_mine(): void
    {
        Tool::factory()->count(13)->for($this->user, 'creator')->create();
        Tool::factory()->create();

        $response = $this->actingAs($this->user)->getJson('/api/tools?mine=1');

        $response->assertJsonPath('meta.total', 13);
        $this->assertStringContainsString('mine=1', $response->json('links.next'));
    }

    public function test_an_invalid_mine_returns_422_with_a_bulgarian_message(): void
    {
        // Only 1 and 0 are accepted in a query string ("true"/"false" are plain text there).
        foreach (['mine=yes', 'mine=2', 'mine=true', 'mine[]=1'] as $query) {
            $this->actingAs($this->user)->getJson("/api/tools?{$query}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors('mine');
        }

        $this->actingAs($this->user)->getJson('/api/tools?mine=yes')
            ->assertJsonPath('errors.mine.0', 'Полето „Само моите“ трябва да е 1 или 0.');
    }

    public function test_invalid_filters_return_422(): void
    {
        $this->actingAs($this->user)->getJson('/api/tools?role=hacker')->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->actingAs($this->user)->getJson('/api/tools?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->actingAs($this->user)->getJson('/api/tools?search[]=a')->assertUnprocessable()->assertJsonValidationErrors('search');
        $this->actingAs($this->user)->getJson('/api/tools?tag[]=a')->assertUnprocessable()->assertJsonValidationErrors('tag');
    }
}
