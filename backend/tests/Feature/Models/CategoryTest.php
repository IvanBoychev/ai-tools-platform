<?php

namespace Tests\Feature\Models;

use App\Models\Category;
use App\Models\Tool;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_tools_relation_returns_the_tools_in_the_category(): void
    {
        $category = Category::factory()->create();
        $tools = Tool::factory()->count(2)->create();
        $category->tools()->attach($tools);

        $this->assertEqualsCanonicalizing($tools->modelKeys(), $category->tools->modelKeys());
    }

    public function test_deleting_a_category_detaches_it_and_keeps_the_tools(): void
    {
        $category = Category::factory()->create();
        $tool = Tool::factory()->create();
        $category->tools()->attach($tool);

        $category->delete();

        $this->assertDatabaseMissing('category_tool', ['category_id' => $category->id]);
        $this->assertModelExists($tool);
    }

    public function test_name_and_slug_must_be_unique(): void
    {
        Category::factory()->create(['name' => 'Testing', 'slug' => 'testing']);

        $this->assertThrows(
            fn () => Category::factory()->create(['name' => 'Testing', 'slug' => 'other']),
            UniqueConstraintViolationException::class,
        );
        $this->assertThrows(
            fn () => Category::factory()->create(['name' => 'Other', 'slug' => 'testing']),
            UniqueConstraintViolationException::class,
        );
    }
}
