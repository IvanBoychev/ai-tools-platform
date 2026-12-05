<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Enums\ToolStatus;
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
    use ProvidesRoles;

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
     * Approve a tool the way the admin UI does: with the `updated_at` the owner saw, which is
     * the tool's current one unless `$body` says otherwise.
     *
     * @param  array<string, mixed>  $body
     */
    protected function approveTool(User $owner, Tool $tool, array $body = []): TestResponse
    {
        return $this->actingAs($owner)->postJson("/api/admin/tools/{$tool->id}/approve", [
            'updated_at' => $tool->fresh()?->updated_at->toJSON(),
            ...$body,
        ]);
    }

    /**
     * Reject a tool the way the admin UI does (see `approveTool()`), with a reason unless `$body` replaces it.
     *
     * @param  array<string, mixed>  $body
     */
    protected function rejectTool(User $owner, Tool $tool, array $body = []): TestResponse
    {
        return $this->actingAs($owner)->postJson("/api/admin/tools/{$tool->id}/reject", [
            'reason' => 'Причина за отказ.',
            'updated_at' => $tool->fresh()?->updated_at->toJSON(),
            ...$body,
        ]);
    }

    /**
     * A tool in the given review state, written by `$author` (a new user when omitted).
     * Reviewed states carry a reviewer, like a real review would.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function toolWithStatus(ToolStatus $status, ?User $author = null, array $attributes = []): Tool
    {
        $factory = match ($status) {
            ToolStatus::Pending => Tool::factory()->pending(),
            ToolStatus::Approved => Tool::factory()->approved(),
            ToolStatus::Rejected => Tool::factory()->rejected(),
        };

        return $factory->for($author ?? User::factory()->create(), 'creator')->create($attributes);
    }

    /**
     * The payload of the edit form left untouched: every field holds what the tool already has
     * (categories, roles and tags in reverse order, which must not count as a change).
     *
     * @return array<string, mixed>
     */
    protected function unchangedPayload(Tool $tool): array
    {
        $tool->load(['categories', 'roles', 'tags']);

        return [
            'name' => $tool->name,
            'url' => $tool->url,
            'documentation_url' => $tool->documentation_url,
            'description' => $tool->description,
            'usage' => $tool->usage,
            'examples' => $tool->examples,
            'category_ids' => $tool->categories->pluck('id')->reverse()->values()->all(),
            'roles' => $tool->roles->map(fn ($toolRole): string => $toolRole->role->value)->reverse()->values()->all(),
            'tags' => $tool->tags->pluck('name')->reverse()->values()->all(),
        ];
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
}
