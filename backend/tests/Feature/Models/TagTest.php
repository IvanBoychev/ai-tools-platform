<?php

namespace Tests\Feature\Models;

use App\Models\Tag;
use App\Models\Tool;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class TagTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_tools_relation_returns_the_tools_with_the_tag(): void
    {
        $tag = Tag::factory()->create();
        $tools = Tool::factory()->count(2)->create();
        $tag->tools()->attach($tools);

        $this->assertEqualsCanonicalizing($tools->modelKeys(), $tag->tools->modelKeys());
    }

    public function test_deleting_a_tag_detaches_it_and_keeps_the_tools(): void
    {
        $tag = Tag::factory()->create();
        $tool = Tool::factory()->create();
        $tag->tools()->attach($tool);

        $tag->delete();

        $this->assertDatabaseMissing('tag_tool', ['tag_id' => $tag->id]);
        $this->assertModelExists($tool);
    }

    public function test_name_and_slug_must_be_unique(): void
    {
        Tag::factory()->create(['name' => 'llm', 'slug' => 'llm']);

        $this->assertThrows(
            fn () => Tag::factory()->create(['name' => 'llm', 'slug' => 'other']),
            UniqueConstraintViolationException::class,
        );
        $this->assertThrows(
            fn () => Tag::factory()->create(['name' => 'other', 'slug' => 'llm']),
            UniqueConstraintViolationException::class,
        );
    }
}
