<?php

namespace Tests\Feature\Models;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\ToolImage;
use App\Models\ToolRole;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ToolTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_creator_is_the_user_who_added_the_tool(): void
    {
        $user = User::factory()->create();

        $tool = Tool::factory()->for($user, 'creator')->create();

        $this->assertTrue($tool->creator->is($user));
    }

    public function test_belongs_to_many_categories_and_tags(): void
    {
        $tool = Tool::factory()->create();
        $categories = Category::factory()->count(2)->create();
        $tags = Tag::factory()->count(3)->create();

        $tool->categories()->attach($categories);
        $tool->tags()->attach($tags);

        $this->assertEqualsCanonicalizing($categories->modelKeys(), $tool->categories->modelKeys());
        $this->assertEqualsCanonicalizing($tags->modelKeys(), $tool->tags->modelKeys());
    }

    public function test_roles_are_tool_role_models_with_enum_values(): void
    {
        $tool = Tool::factory()->withRoles(Role::Backend, Role::Qa)->create();

        $this->assertContainsOnlyInstancesOf(ToolRole::class, $tool->roles);
        $this->assertEqualsCanonicalizing([Role::Backend, Role::Qa], $tool->roles->pluck('role')->all());
    }

    public function test_images_belong_to_the_tool(): void
    {
        $tool = Tool::factory()->create();
        $images = ToolImage::factory()->count(2)->for($tool)->create();

        $this->assertEqualsCanonicalizing($images->modelKeys(), $tool->images->modelKeys());
    }

    public function test_deleting_a_tool_removes_its_pivot_rows_roles_and_images_but_keeps_categories_and_tags(): void
    {
        $tool = Tool::factory()->withRoles(Role::Pm, Role::Designer)->create();
        $category = Category::factory()->create();
        $tag = Tag::factory()->create();
        $tool->categories()->attach($category);
        $tool->tags()->attach($tag);
        ToolImage::factory()->for($tool)->create();

        $tool->delete();

        $this->assertDatabaseMissing('tools', ['id' => $tool->id]);
        $this->assertDatabaseMissing('category_tool', ['tool_id' => $tool->id]);
        $this->assertDatabaseMissing('tag_tool', ['tool_id' => $tool->id]);
        $this->assertDatabaseMissing('tool_roles', ['tool_id' => $tool->id]);
        $this->assertDatabaseMissing('tool_images', ['tool_id' => $tool->id]);
        $this->assertModelExists($category);
        $this->assertModelExists($tag);
    }

    public function test_deleting_the_creator_keeps_the_tool_without_a_creator(): void
    {
        $user = User::factory()->create();
        $tool = Tool::factory()->for($user, 'creator')->create();

        $user->delete();

        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'user_id' => null]);
        $this->assertNull($tool->fresh()->creator);
    }

    public function test_a_tool_can_be_created_without_a_creator(): void
    {
        $tool = Tool::factory()->withoutCreator()->create();

        $this->assertNull($tool->user_id);
    }

    public function test_tool_names_must_be_unique(): void
    {
        Tool::factory()->create(['name' => 'ChatGPT']);

        $this->assertThrows(
            fn () => Tool::factory()->create(['name' => 'ChatGPT']),
            UniqueConstraintViolationException::class,
        );
    }

    public function test_the_creator_is_not_mass_assignable(): void
    {
        $user = User::factory()->create();

        $tool = (new Tool)->fill(['name' => 'Some tool', 'user_id' => $user->id]);

        $this->assertNull($tool->user_id);
        $this->assertSame('Some tool', $tool->name);
    }
}
