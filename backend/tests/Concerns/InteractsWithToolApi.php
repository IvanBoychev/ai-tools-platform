<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Helpers shared by the tools API tests.
 */
trait InteractsWithToolApi
{
    /**
     * A payload the API accepts, with the given fields replaced. A `null` value means "missing"
     * (the API treats empty and absent input the same way).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function validToolPayload(array $overrides = []): array
    {
        return [
            'name' => 'Some New Tool',
            'url' => 'https://example.com',
            'documentation_url' => 'https://example.com/docs',
            'description' => 'Short description.',
            'usage' => 'Use it **like this**.',
            'examples' => 'An example.',
            'category_ids' => [Category::factory()->create()->id],
            'roles' => ['backend', 'qa'],
            'tags' => ['AI', 'Testing'],
            ...$overrides,
        ];
    }

    /**
     * Create a tool the way the frontend does: a multipart form request (needed to send files).
     *
     * @param  array<string, mixed>  $payload
     */
    protected function postTool(User $user, array $payload): TestResponse
    {
        return $this->actingAs($user)->post('/api/tools', $payload, ['Accept' => 'application/json']);
    }

    /**
     * Update a tool the way the frontend does: POST with `_method=PUT` as a form request.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function putTool(User $user, Tool $tool, array $payload): TestResponse
    {
        return $this->actingAs($user)->post(
            "/api/tools/{$tool->id}",
            ['_method' => 'PUT', ...$payload],
            ['Accept' => 'application/json'],
        );
    }

    /**
     * A tool with its relations in one call.
     *
     * @param  list<Category>  $categories
     * @param  list<Role>  $roles
     * @param  list<Tag>  $tags
     * @param  array<string, mixed>  $attributes
     */
    protected function makeTool(array $attributes = [], array $categories = [], array $roles = [], array $tags = []): Tool
    {
        $tool = Tool::factory()->create($attributes);
        $tool->categories()->attach(array_map(fn (Category $category) => $category->id, $categories));
        $tool->tags()->attach(array_map(fn (Tag $tag) => $tag->id, $tags));
        $tool->roles()->createMany(array_map(fn (Role $role) => ['role' => $role], $roles));

        return $tool;
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function allRoles(): array
    {
        return [
            'owner' => [Role::Owner],
            'backend' => [Role::Backend],
            'frontend' => [Role::Frontend],
            'pm' => [Role::Pm],
            'qa' => [Role::Qa],
            'designer' => [Role::Designer],
        ];
    }

    /**
     * Every role except the owner, who may change any tool.
     *
     * @return array<string, array{Role}>
     */
    public static function nonOwnerRoles(): array
    {
        return array_diff_key(self::allRoles(), ['owner' => true]);
    }
}
