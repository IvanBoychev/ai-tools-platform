<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Tag;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class TagControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_lists_the_tags_of_visible_tools_by_name(): void
    {
        $zeta = Tag::factory()->create(['name' => 'zeta', 'slug' => 'zeta']);
        $alpha = Tag::factory()->create(['name' => 'alpha', 'slug' => 'alpha']);
        $beta = Tag::factory()->create(['name' => 'beta', 'slug' => 'beta']);
        Tool::factory()->create()->tags()->attach([$zeta->id, $alpha->id]);
        Tool::factory()->create()->tags()->attach([$beta->id, $alpha->id]); // alpha is on two tools: listed once

        $response = $this->actingAs(User::factory()->create())->getJson('/api/tags');

        $response->assertOk();
        $response->assertExactJson([
            ['id' => $alpha->id, 'name' => 'alpha', 'slug' => 'alpha'],
            ['id' => $beta->id, 'name' => 'beta', 'slug' => 'beta'],
            ['id' => $zeta->id, 'name' => 'zeta', 'slug' => 'zeta'],
        ]);
    }

    public function test_returns_an_empty_list_when_there_are_no_tags(): void
    {
        $response = $this->actingAs(User::factory()->create())->getJson('/api/tags');

        $response->assertOk();
        $response->assertExactJson([]);
    }

    public function test_a_tag_on_no_tool_is_not_listed(): void
    {
        Tag::factory()->create(['name' => 'orphan', 'slug' => 'orphan']);

        $response = $this->actingAs(User::factory()->create())->getJson('/api/tags');

        $response->assertExactJson([]);
    }

    public function test_tags_cannot_be_created_directly(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/tags', ['name' => 'x']);

        $response->assertStatus(405);
        $this->assertDatabaseCount('tags', 0);
    }
}
