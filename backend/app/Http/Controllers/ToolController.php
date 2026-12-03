<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreToolRequest;
use App\Http\Requests\ToolIndexRequest;
use App\Http\Requests\UpdateToolRequest;
use App\Http\Resources\ToolListResource;
use App\Http\Resources\ToolResource;
use App\Models\Tag;
use App\Models\Tool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Authorization lives in `ToolPolicy` and is applied by the `can` middleware in routes/api.php.
 */
class ToolController extends Controller
{
    private const PER_PAGE = 12;

    /**
     * Newest first, 12 per page. Filters combine with AND and only take one value each.
     */
    public function index(ToolIndexRequest $request): AnonymousResourceCollection
    {
        $search = $request->validated('search');
        $role = $request->validated('role');
        $category = $request->validated('category');
        $tag = $request->validated('tag');

        $tools = Tool::query()
            ->with(['categories', 'roles'])
            ->when($search !== null, fn ($query) => $query->nameContains($search))
            ->when($role !== null, fn ($query) => $query->recommendedFor(Role::from($role)))
            ->when($category !== null, fn ($query) => $query->inCategory($category))
            ->when($tag !== null, fn ($query) => $query->taggedWith($tag))
            ->latest()
            ->orderByDesc('id') // stable order when timestamps are equal
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return ToolListResource::collection($tools);
    }

    public function store(StoreToolRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $tool = DB::transaction(function () use ($request, $validated): Tool {
            $tool = new Tool($this->toolAttributes($validated));
            $tool->creator()->associate($request->user());
            $tool->save();

            $this->syncRelations($tool, $validated);

            return $tool;
        });

        return $this->resourceFor($tool)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Tool $tool): ToolResource
    {
        return $this->resourceFor($tool);
    }

    /**
     * Replaces the whole tool, like submitting the edit form: fields and relations that
     * are left out of the request are cleared. Sent as POST with `_method=PUT`.
     */
    public function update(UpdateToolRequest $request, Tool $tool): ToolResource
    {
        $validated = $request->validated();

        DB::transaction(function () use ($tool, $validated): void {
            $tool->fill($this->toolAttributes($validated))->save();

            $this->syncRelations($tool, $validated);
        });

        return $this->resourceFor($tool);
    }

    public function destroy(Tool $tool): Response
    {
        $tool->delete();

        return response()->noContent();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function toolAttributes(array $validated): array
    {
        return [
            'documentation_url' => null,
            'examples' => null,
            ...Arr::only($validated, ['name', 'url', 'documentation_url', 'description', 'usage', 'examples']),
        ];
    }

    /**
     * Replace categories, roles and tags with the submitted ones. Tags are created on the
     * fly and matched by slug, so "claude" reuses an existing "Claude".
     *
     * @param  array<string, mixed>  $validated
     */
    private function syncRelations(Tool $tool, array $validated): void
    {
        $tool->categories()->sync($validated['category_ids']);

        // ToolRole has no primary key, so replace the rows with query-level calls.
        $tool->roles()->delete();
        $tool->roles()->createMany(array_map(
            fn (string $role): array => ['role' => Role::from($role)],
            $validated['roles'],
        ));

        $tool->tags()->sync(array_map(
            fn (string $name): int => Tag::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id,
            $validated['tags'] ?? [],
        ));
    }

    private function resourceFor(Tool $tool): ToolResource
    {
        return new ToolResource($tool->load(['creator', 'categories', 'tags', 'roles']));
    }
}
