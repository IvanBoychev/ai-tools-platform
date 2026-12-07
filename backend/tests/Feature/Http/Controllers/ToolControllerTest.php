<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

class ToolControllerTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function endpoints(): array
    {
        return [
            'list tools' => ['GET', '/api/tools'],
            'create tool' => ['POST', '/api/tools'],
            'show tool' => ['GET', '/api/tools/1'],
            'update tool' => ['PUT', '/api/tools/1'],
            'delete tool' => ['DELETE', '/api/tools/1'],
            'list categories' => ['GET', '/api/categories'],
            'create category' => ['POST', '/api/categories'],
            'list tags' => ['GET', '/api/tags'],
            'list roles' => ['GET', '/api/roles'],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_guest_gets_401_on_every_endpoint(string $method, string $uri): void
    {
        $response = $this->json($method, $uri);

        $response->assertUnauthorized();
    }

    public function test_guest_gets_401_on_update_sent_as_post_with_method_override(): void
    {
        $tool = Tool::factory()->create();

        $response = $this->post("/api/tools/{$tool->id}", ['_method' => 'PUT'], ['Accept' => 'application/json']);

        $response->assertUnauthorized();
    }

    public function test_guest_cannot_create_update_or_delete_anything(): void
    {
        $tool = Tool::factory()->create(['name' => 'Untouched']);
        $payload = $this->validToolPayload();

        $this->postJson('/api/tools', $payload)->assertUnauthorized();
        $this->post("/api/tools/{$tool->id}", ['_method' => 'PUT', ...$payload], ['Accept' => 'application/json'])->assertUnauthorized();
        $this->deleteJson("/api/tools/{$tool->id}")->assertUnauthorized();

        $this->assertDatabaseCount('tools', 1);
        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'Untouched']);
    }

    #[DataProvider('allRoles')]
    public function test_every_role_can_create_a_tool_and_becomes_its_creator(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        $someoneElse = User::factory()->create();
        $category = Category::factory()->create();
        Tag::factory()->create(['name' => 'Testing', 'slug' => 'testing']);

        $response = $this->actingAs($user)->postJson('/api/tools', $this->validToolPayload([
            'category_ids' => [$category->id],
            'roles' => ['qa', 'backend'],
            'tags' => ['AI', 'Testing'],
            'user_id' => $someoneElse->id, // must be ignored
        ]));

        $response->assertCreated();
        $response->assertJsonPath('name', 'Some New Tool');
        $response->assertJsonPath('creator', ['id' => $user->id, 'name' => $user->name]);
        $response->assertJsonPath('can', ['update' => true, 'delete' => true, 'review' => $role === Role::Owner]);

        $tool = Tool::where('name', 'Some New Tool')->sole();
        $this->assertSame($user->id, $tool->user_id);
        $this->assertSame([$category->id], $tool->categories->modelKeys());
        $this->assertEqualsCanonicalizing([Role::Qa, Role::Backend], $tool->roles->pluck('role')->all());
        $this->assertEqualsCanonicalizing(['AI', 'Testing'], $tool->tags->pluck('name')->all());
    }

    public function test_creating_with_only_the_required_fields_leaves_the_optional_ones_empty(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/tools', $this->validToolPayload([
            'documentation_url' => null,
            'examples' => null,
            'tags' => null,
        ]));

        $response->assertCreated();
        $response->assertJsonPath('documentation_url', null);
        $response->assertJsonPath('examples', null);
        $response->assertJsonPath('tags', []);
    }

    public function test_show_returns_the_full_tool_as_flat_json(): void
    {
        $creator = User::factory()->create();
        $category = Category::factory()->create(['name' => 'Testing', 'slug' => 'testing']);
        $tag = Tag::factory()->create(['name' => 'llm', 'slug' => 'llm']);
        $tool = $this->makeTool(
            ['user_id' => $creator->id, 'name' => 'Claude', 'url' => 'https://claude.ai', 'documentation_url' => 'https://docs.claude.com', 'examples' => 'Ex'],
            [$category],
            [Role::Qa, Role::Backend],
            [$tag],
        );

        $response = $this->actingAs($creator)->getJson("/api/tools/{$tool->id}");

        $response->assertOk();
        $response->assertJson([
            'id' => $tool->id,
            'name' => 'Claude',
            'url' => 'https://claude.ai',
            'documentation_url' => 'https://docs.claude.com',
            'description' => $tool->description,
            'usage' => $tool->usage,
            'examples' => 'Ex',
            'creator' => ['id' => $creator->id, 'name' => $creator->name],
            'categories' => [['id' => $category->id, 'name' => 'Testing', 'slug' => 'testing']],
            'tags' => [['id' => $tag->id, 'name' => 'llm', 'slug' => 'llm']],
            // roles come in enum order, not alphabetical
            'roles' => [['value' => 'backend', 'label' => 'Backend'], ['value' => 'qa', 'label' => 'QA']],
            'can' => ['update' => true, 'delete' => true, 'review' => false],
        ]);
        $response->assertJsonStructure(['id', 'name', 'url', 'documentation_url', 'description', 'usage', 'examples', 'creator', 'categories', 'tags', 'roles', 'images', 'image', 'can', 'created_at', 'updated_at']);
        $response->assertJsonMissingPath('data');
        $response->assertJsonPath('images', []);
        $response->assertJsonPath('image', null);
    }

    public function test_show_of_a_tool_without_a_creator_returns_a_null_creator(): void
    {
        $tool = Tool::factory()->withoutCreator()->create();

        $response = $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}");

        $response->assertOk();
        $response->assertJsonPath('creator', null);
    }

    public function test_can_flags_are_true_for_the_creator(): void
    {
        $creator = User::factory()->withRole(Role::Designer)->create();
        $tool = Tool::factory()->for($creator, 'creator')->create();

        $response = $this->actingAs($creator)->getJson("/api/tools/{$tool->id}");

        // The author may change and delete the tool, but never review it (not even an approved one).
        $response->assertJsonPath('can', ['update' => true, 'delete' => true, 'review' => false]);
    }

    public function test_can_flags_are_true_for_an_owner_who_is_not_the_creator(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = Tool::factory()->create();

        $response = $this->actingAs($owner)->getJson("/api/tools/{$tool->id}");

        $response->assertJsonPath('can', ['update' => true, 'delete' => true, 'review' => true]);
    }

    public function test_can_review_follows_the_review_policy_on_a_pending_tool(): void
    {
        $author = User::factory()->withRole(Role::Frontend)->create();
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending, $author);

        // The two people who can open a pending tool: only the owner may review it.
        $this->actingAs($owner)->getJson("/api/tools/{$tool->id}")->assertJsonPath('can.review', true);
        $this->actingAs($author)->getJson("/api/tools/{$tool->id}")->assertJsonPath('can.review', false);
    }

    public function test_can_flags_are_false_for_someone_else(): void
    {
        $other = User::factory()->withRole(Role::Backend)->create();
        $tool = Tool::factory()->create();

        $response = $this->actingAs($other)->getJson("/api/tools/{$tool->id}");

        $response->assertOk();
        $response->assertJsonPath('can', ['update' => false, 'delete' => false, 'review' => false]);
    }

    public function test_can_flags_are_false_for_a_member_on_a_tool_without_a_creator_and_true_for_an_owner(): void
    {
        $tool = Tool::factory()->withoutCreator()->create();

        $member = $this->actingAs(User::factory()->withRole(Role::Pm)->create())->getJson("/api/tools/{$tool->id}");
        $owner = $this->actingAs(User::factory()->withRole(Role::Owner)->create())->getJson("/api/tools/{$tool->id}");

        $member->assertJsonPath('can', ['update' => false, 'delete' => false, 'review' => false]);
        $owner->assertJsonPath('can', ['update' => true, 'delete' => true, 'review' => true]);
    }

    public function test_the_creator_can_update_a_tool_via_post_with_method_override(): void
    {
        $creator = User::factory()->withRole(Role::Qa)->create();
        $oldCategory = Category::factory()->create();
        $newCategory = Category::factory()->create();
        $oldTag = Tag::factory()->create(['name' => 'old', 'slug' => 'old']);
        $tool = $this->makeTool(['user_id' => $creator->id, 'name' => 'Before'], [$oldCategory], [Role::Backend, Role::Frontend], [$oldTag]);

        $response = $this->putTool($creator, $tool, $this->validToolPayload([
            'name' => 'After',
            'category_ids' => [$newCategory->id],
            'roles' => ['pm'],
            'tags' => ['fresh'],
        ]));

        $response->assertOk();
        $response->assertJsonPath('name', 'After');
        $response->assertJsonPath('roles', [['value' => 'pm', 'label' => 'PM']]);
        $tool->refresh();
        $this->assertSame('After', $tool->name);
        $this->assertSame($creator->id, $tool->user_id);
        $this->assertSame([$newCategory->id], $tool->categories->modelKeys());
        $this->assertSame([Role::Pm], $tool->roles->pluck('role')->all());
        $this->assertSame(['fresh'], $tool->tags->pluck('name')->all());
        $this->assertDatabaseCount('tools', 1);
        $this->assertModelExists($oldTag); // tags are shared: only detached
    }

    public function test_an_owner_can_update_someone_elses_tool_without_taking_it_over(): void
    {
        $creator = User::factory()->create();
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = Tool::factory()->for($creator, 'creator')->create(['name' => 'Before']);

        $response = $this->putTool($owner, $tool, $this->validToolPayload(['name' => 'Edited by owner']));

        $response->assertOk();
        $response->assertJsonPath('creator.id', $creator->id);
        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'Edited by owner', 'user_id' => $creator->id]);
    }

    public function test_update_replaces_the_whole_tool_so_omitted_optional_fields_are_cleared(): void
    {
        $creator = User::factory()->create();
        $tag = Tag::factory()->create();
        $tool = $this->makeTool(
            ['user_id' => $creator->id, 'documentation_url' => 'https://docs.example.com', 'examples' => 'Old example'],
            [],
            [],
            [$tag],
        );

        $response = $this->putTool($creator, $tool, $this->validToolPayload([
            'documentation_url' => null,
            'examples' => null,
            'tags' => null,
        ]));

        $response->assertOk();
        $tool->refresh();
        $this->assertNull($tool->documentation_url);
        $this->assertNull($tool->examples);
        $this->assertCount(0, $tool->tags);
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_someone_else_gets_403_on_update_and_the_tool_is_unchanged(Role $role): void
    {
        $other = User::factory()->withRole($role)->create();
        $tool = $this->makeTool(['name' => 'Original'], [Category::factory()->create()], [Role::Backend]);

        $response = $this->putTool($other, $tool, $this->validToolPayload(['name' => 'Hijacked', 'roles' => ['pm']]));

        $response->assertForbidden();
        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'Original']);
        $this->assertSame([Role::Backend], $tool->fresh()->roles->pluck('role')->all());
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_someone_else_gets_403_on_delete_and_the_tool_stays(Role $role): void
    {
        $other = User::factory()->withRole($role)->create();
        $tool = Tool::factory()->create();

        $response = $this->actingAs($other)->deleteJson("/api/tools/{$tool->id}");

        $response->assertForbidden();
        $this->assertModelExists($tool);
    }

    public function test_authorization_is_checked_before_validation(): void
    {
        $other = User::factory()->withRole(Role::Backend)->create();
        $tool = Tool::factory()->create();

        $response = $this->putTool($other, $tool, []);

        $response->assertForbidden();
    }

    public function test_the_creator_can_delete_their_tool_with_its_pivot_rows(): void
    {
        $creator = User::factory()->create();
        $tool = $this->makeTool(['user_id' => $creator->id], [Category::factory()->create()], [Role::Qa], [Tag::factory()->create()]);

        $response = $this->actingAs($creator)->deleteJson("/api/tools/{$tool->id}");

        $response->assertNoContent();
        $this->assertModelMissing($tool);
        $this->assertDatabaseMissing('tool_roles', ['tool_id' => $tool->id]);
        $this->assertDatabaseMissing('category_tool', ['tool_id' => $tool->id]);
        $this->assertDatabaseMissing('tag_tool', ['tool_id' => $tool->id]);
        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseCount('tags', 1);
    }

    public function test_an_owner_can_delete_someone_elses_tool(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = Tool::factory()->create();

        $response = $this->actingAs($owner)->deleteJson("/api/tools/{$tool->id}");

        $response->assertNoContent();
        $this->assertModelMissing($tool);
    }

    public function test_a_missing_tool_returns_404_on_show_update_and_delete(): void
    {
        $user = User::factory()->withRole(Role::Owner)->create();

        $this->actingAs($user)->getJson('/api/tools/999999')->assertNotFound();
        $this->actingAs($user)->post('/api/tools/999999', ['_method' => 'PUT', ...$this->validToolPayload()], ['Accept' => 'application/json'])->assertNotFound();
        $this->actingAs($user)->deleteJson('/api/tools/999999')->assertNotFound();
    }
}
