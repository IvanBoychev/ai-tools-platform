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
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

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
        $mine = $request->boolean('mine'); // absent or 0 = no effect

        $tools = Tool::query()
            ->with(['categories', 'roles', 'images'])
            ->when($search !== null, fn ($query) => $query->nameContains($search))
            ->when($role !== null, fn ($query) => $query->recommendedFor(Role::from($role)))
            ->when($category !== null, fn ($query) => $query->inCategory($category))
            ->when($tag !== null, fn ($query) => $query->taggedWith($tag))
            ->when($mine, fn ($query) => $query->createdBy($request->user()))
            ->latest()
            ->orderByDesc('id') // stable order when timestamps are equal
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return ToolListResource::collection($tools);
    }

    public function store(StoreToolRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Files are written inside the transaction, so a failure must remove them again.
        $tool = $this->withFileCleanupOnFailure(function (array &$storedPaths) use ($request, $validated): Tool {
            return DB::transaction(function () use ($request, $validated, &$storedPaths): Tool {
                $tool = new Tool($this->toolAttributes($validated));
                $tool->creator()->associate($request->user());
                $tool->save();

                $this->syncRelations($tool, $validated);
                $this->storeImages($tool, $request->file('images') ?? [], $storedPaths);

                return $tool;
            });
        });

        return $this->resourceFor($tool)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Tool $tool): ToolResource
    {
        return $this->resourceFor($tool);
    }

    /**
     * Replaces the whole tool, like submitting the edit form: fields and relations that
     * are left out of the request are cleared (images are the exception: existing ones stay
     * unless listed in `remove_image_ids`). Sent as POST with `_method=PUT`.
     */
    public function update(UpdateToolRequest $request, Tool $tool): ToolResource
    {
        $validated = $request->validated();

        $removedPaths = $this->withFileCleanupOnFailure(function (array &$storedPaths) use ($request, $tool, $validated): array {
            return DB::transaction(function () use ($request, $tool, $validated, &$storedPaths): array {
                $tool->fill($this->toolAttributes($validated))->save();

                $this->syncRelations($tool, $validated);
                $removedPaths = $this->removeImages($tool, $validated['remove_image_ids'] ?? []);
                $this->storeImages($tool, $request->file('images') ?? [], $storedPaths);

                return $removedPaths;
            });
        });

        // Only after the commit: if the transaction had failed, the old files must still exist.
        Storage::disk('public')->delete($removedPaths);

        return $this->resourceFor($tool);
    }

    public function destroy(Tool $tool): Response
    {
        $tool->delete(); // image rows go with it (cascade)

        Storage::disk('public')->deleteDirectory("tools/{$tool->id}");

        return response()->noContent();
    }

    /**
     * Run the callback; if it throws, delete the files it wrote and rethrow. The callback
     * gets the list of written paths by reference and must add each path right after
     * writing the file. A closure that captures the list by value would silently break this.
     *
     * @template TReturn
     *
     * @param  Closure(list<string>): TReturn  $callback
     * @return TReturn
     */
    private function withFileCleanupOnFailure(Closure $callback): mixed
    {
        $storedPaths = [];

        try {
            return $callback($storedPaths);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);

            throw $exception;
        }
    }

    /**
     * Save the uploaded files under `tools/{id}/` and add a row for each, after the existing
     * images in display order. Each path is recorded right after its file is written.
     *
     * @param  array<int, UploadedFile>  $files
     * @param  list<string>  $storedPaths
     */
    private function storeImages(Tool $tool, array $files, array &$storedPaths): void
    {
        $sortOrder = (int) $tool->images()->reorder()->max('sort_order');

        foreach ($files as $file) {
            $path = $file->store("tools/{$tool->id}", 'public');

            if ($path === false) {
                throw new RuntimeException('Could not store the uploaded image.');
            }

            $storedPaths[] = $path;

            $tool->images()->create([
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 255, ''),
                'size' => $file->getSize(),
                'sort_order' => ++$sortOrder,
            ]);
        }
    }

    /**
     * Delete the image rows and return their file paths; the files are deleted after commit.
     * The ids were validated to belong to this tool.
     *
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function removeImages(Tool $tool, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $images = $tool->images()->whereIn('id', $ids)->get();

        $tool->images()->reorder()->whereIn('id', $images->modelKeys())->delete();

        return $images->pluck('path')->all();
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
        return new ToolResource($tool->load(['creator', 'categories', 'tags', 'roles', 'images']));
    }
}
