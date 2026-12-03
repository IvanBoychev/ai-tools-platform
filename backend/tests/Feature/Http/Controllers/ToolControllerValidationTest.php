<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Category;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

class ToolControllerValidationTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    /**
     * Invalid input as `[overrides of a valid payload, the field that must be reported]`.
     * A `null` override means the field is missing.
     *
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing name' => [['name' => null], 'name'],
            'name too long' => [['name' => str_repeat('a', 121)], 'name'],
            'name is not text' => [['name' => ['x']], 'name'],
            'missing url' => [['url' => null], 'url'],
            'javascript url' => [['url' => 'javascript:alert(1)'], 'url'],
            'ftp url' => [['url' => 'ftp://example.com/file'], 'url'],
            'not a url' => [['url' => 'not a url'], 'url'],
            'url too long' => [['url' => 'https://example.com/'.str_repeat('a', 2050)], 'url'],
            'javascript documentation url' => [['documentation_url' => 'javascript:alert(1)'], 'documentation_url'],
            'data documentation url' => [['documentation_url' => 'data:text/html,<script>alert(1)</script>'], 'documentation_url'],
            'missing description' => [['description' => null], 'description'],
            'description too long' => [['description' => str_repeat('a', 1001)], 'description'],
            'missing usage' => [['usage' => null], 'usage'],
            'usage too long' => [['usage' => str_repeat('a', 20001)], 'usage'],
            'examples too long' => [['examples' => str_repeat('a', 20001)], 'examples'],
            'missing categories' => [['category_ids' => null], 'category_ids'],
            'empty categories' => [['category_ids' => []], 'category_ids'],
            'categories not a list' => [['category_ids' => 'abc'], 'category_ids'],
            'unknown category' => [['category_ids' => [999999]], 'category_ids.0'],
            'category id not a number' => [['category_ids' => ['abc']], 'category_ids.0'],
            'missing roles' => [['roles' => null], 'roles'],
            'empty roles' => [['roles' => []], 'roles'],
            'roles not a list' => [['roles' => 'backend'], 'roles'],
            'unknown role' => [['roles' => ['hacker']], 'roles.0'],
            'duplicate roles' => [['roles' => ['qa', 'qa']], 'roles.0'],
            'tags not a list' => [['tags' => 'ai'], 'tags'],
            'eleven distinct tags' => [['tags' => ['t1', 't2', 't3', 't4', 't5', 't6', 't7', 't8', 't9', 't10', 't11']], 'tags'],
            'tag too long' => [['tags' => [str_repeat('a', 41)]], 'tags.0'],
            'tag without letters or digits' => [['tags' => ['!!!']], 'tags.0'],
            'tag is not text' => [['tags' => [['nested']]], 'tags.0'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function test_create_rejects_invalid_input_and_stores_nothing(array $overrides, string $errorKey): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/tools', $this->validToolPayload($overrides));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors($errorKey);
        $this->assertDatabaseCount('tools', 0);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function test_update_rejects_invalid_input_and_changes_nothing(array $overrides, string $errorKey): void
    {
        $creator = User::factory()->create();
        $tool = Tool::factory()->for($creator, 'creator')->create(['name' => 'Original']);

        $response = $this->putTool($creator, $tool, $this->validToolPayload($overrides));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors($errorKey);
        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'Original']);
    }

    public function test_duplicate_category_ids_are_rejected(): void
    {
        $category = Category::factory()->create();

        $response = $this->actingAs(User::factory()->create())->postJson('/api/tools', $this->validToolPayload([
            'category_ids' => [$category->id, $category->id],
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('category_ids.0');
    }

    public function test_validation_errors_are_in_bulgarian(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/tools', $this->validToolPayload([
            'name' => null,
            'url' => 'javascript:alert(1)',
            'roles' => [],
            'category_ids' => [],
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([
            'name' => 'Полето „Име“ е задължително.',
            'url' => 'Полето „Линк“ трябва да е валиден линк (http или https).',
            'roles' => 'Полето „Препоръчани роли“ е задължително.',
            'category_ids' => 'Полето „Категории“ е задължително.',
        ]);
    }

    public function test_a_duplicate_name_is_rejected(): void
    {
        Tool::factory()->create(['name' => 'Claude']);

        $response = $this->actingAs(User::factory()->create())->postJson('/api/tools', $this->validToolPayload(['name' => 'Claude']));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name' => 'Вече има запис с такова „Име“.']);
        $this->assertDatabaseCount('tools', 1);
    }

    public function test_a_name_that_differs_only_in_letter_case_is_a_duplicate(): void
    {
        Tool::factory()->create(['name' => 'Claude']);

        $response = $this->actingAs(User::factory()->create())->postJson('/api/tools', $this->validToolPayload(['name' => 'claude']));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('tools', 1);
    }

    public function test_surrounding_spaces_do_not_hide_a_duplicate_name(): void
    {
        Tool::factory()->create(['name' => 'Claude']);

        $response = $this->actingAs(User::factory()->create())->postJson('/api/tools', $this->validToolPayload(['name' => '  CLAUDE  ']));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
    }

    public function test_update_may_keep_the_tools_own_name_even_with_different_letter_case(): void
    {
        $creator = User::factory()->create();
        $tool = Tool::factory()->for($creator, 'creator')->create(['name' => 'Claude']);

        $same = $this->putTool($creator, $tool, $this->validToolPayload(['name' => 'Claude']));
        $recased = $this->putTool($creator, $tool, $this->validToolPayload(['name' => 'CLAUDE']));

        $same->assertOk();
        $recased->assertOk();
        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'CLAUDE']);
    }

    public function test_update_rejects_another_tools_name_in_a_different_letter_case(): void
    {
        $creator = User::factory()->create();
        Tool::factory()->create(['name' => 'Claude']);
        $tool = Tool::factory()->for($creator, 'creator')->create(['name' => 'Mine']);

        $response = $this->putTool($creator, $tool, $this->validToolPayload(['name' => 'claude']));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'Mine']);
    }

    public function test_tags_are_created_on_the_fly_and_deduplicated_by_slug(): void
    {
        $existing = Tag::factory()->create(['name' => 'Existing', 'slug' => 'existing']);

        $response = $this->actingAs(User::factory()->create())->postJson('/api/tools', $this->validToolPayload([
            'tags' => [' AI ', 'ai', 'Existing', 'New tag', '', '   ', 'NEW TAG'],
        ]));

        $response->assertCreated();
        $tool = Tool::where('name', 'Some New Tool')->sole();
        $this->assertEqualsCanonicalizing(['AI', 'Existing', 'New tag'], $tool->tags->pluck('name')->all()); // first spelling wins
        $this->assertDatabaseCount('tags', 3);
        $this->assertTrue($tool->tags->contains($existing));
    }

    public function test_a_tag_that_differs_only_in_letter_case_reuses_the_existing_tag(): void
    {
        $existing = Tag::factory()->create(['name' => 'Claude', 'slug' => 'claude']);

        $response = $this->actingAs(User::factory()->create())->postJson('/api/tools', $this->validToolPayload(['tags' => ['claude']]));

        $response->assertCreated();
        $this->assertDatabaseCount('tags', 1);
        $tool = Tool::where('name', 'Some New Tool')->sole();
        $this->assertSame([$existing->id], $tool->tags->modelKeys());
        $this->assertSame('Claude', $tool->tags->sole()->name);
    }

    public function test_the_tag_limit_applies_after_duplicates_are_collapsed(): void
    {
        $tags = [...array_map(fn (int $n) => "Tag {$n}", range(1, 10)), 'tag 1', 'TAG 2']; // 12 entries, 10 distinct

        $response = $this->actingAs(User::factory()->create())->postJson('/api/tools', $this->validToolPayload(['tags' => $tags]));

        $response->assertCreated();
        $this->assertDatabaseCount('tags', 10);
    }

    public function test_a_tool_without_tags_gets_none(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/tools', $this->validToolPayload(['tags' => null]));

        $response->assertCreated();
        $this->assertDatabaseCount('tags', 0);
    }
}
