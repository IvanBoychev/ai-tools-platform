<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Http\Requests\StoreToolRequest;
use App\Http\Requests\ToolIndexRequest;
use App\Http\Requests\UpdateToolRequest;
use App\Http\Resources\ToolListResource;
use App\Http\Resources\ToolResource;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CacheInvalidator;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
 * Which tools a user can open is `Tool::visibleTo()`: the `{tool}` route binding applies it to
 * show, update and delete (a hidden tool is a 404). The list is a separate rule: see `index()`.
 */
class ToolController extends Controller
{
    private const PER_PAGE = 12;

    /**
     * Newest first, 12 per page. Filters combine with AND and only take one value each.
     *
     * The catalogue is approved tools only, for everyone including the owner (Day 5, D2).
     * `mine=1` is the caller's own tools in any status (the profile page). Absent or `0` = the catalogue.
     */
    public function index(ToolIndexRequest $request): AnonymousResourceCollection
    {
        $search = $request->validated('search');
        $role = $request->validated('role');
        $category = $request->validated('category');
        $tag = $request->validated('tag');
        $mine = $request->boolean('mine');

        $tools = Tool::query()
            ->with(['categories', 'roles', 'images'])
            ->withRatingSummary($request->user()) // average, count and the caller's own rating: no query per row
            ->when(
                $mine,
                fn ($query) => $query->createdBy($request->user()),
                fn ($query) => $query->approved(),
            )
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

    /**
     * A new tool is `pending` until the owner approves it; the owner's own tools are approved
     * straight away. The status never comes from the request.
     */
    public function store(StoreToolRequest $request, AuditLogger $audit, CacheInvalidator $cache): JsonResponse
    {
        $validated = $request->validated();

        // Files are written inside the transaction, so a failure must remove them again.
        $tool = $this->withFileCleanupOnFailure(function (array &$storedPaths) use ($request, $validated, $audit, $cache): Tool {
            return DB::transaction(function () use ($request, $validated, $audit, $cache, &$storedPaths): Tool {
                $tool = new Tool($this->toolAttributes($validated));
                $tool->creator()->associate($request->user());
                $tool->assignInitialStatus($request->user());
                $tool->save();

                $this->syncRelations($tool, $validated);
                $this->storeImages($tool, $request->file('images') ?? [], $storedPaths);

                $audit->log(AuditAction::ToolCreated, $tool, ['status' => $tool->status->value]);
                $cache->forgetToolCaches();

                return $tool;
            });
        });

        return $this->resourceFor($tool, $request->user())->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, Tool $tool): ToolResource
    {
        return $this->resourceFor($tool, $request->user());
    }

    /**
     * Replaces the whole tool, like submitting the edit form: fields and relations that
     * are left out of the request are cleared (images are the exception: existing ones stay
     * unless listed in `remove_image_ids`). Sent as POST with `_method=PUT`.
     *
     * The changes are worked out first (changed fields, relations and images). Only a real
     * change by a non-owner sends the tool back to `pending`; saving the form untouched changes
     * nothing and writes no audit row. The owner's edits keep the status.
     */
    public function update(UpdateToolRequest $request, Tool $tool, AuditLogger $audit, CacheInvalidator $cache): ToolResource
    {
        $validated = $request->validated();

        $removedPaths = $this->withFileCleanupOnFailure(function (array &$storedPaths) use ($request, $tool, $validated, $audit, $cache): array {
            return DB::transaction(function () use ($request, $tool, $validated, $audit, $cache, &$storedPaths): array {
                // The route binding read the tool before this transaction. Read it again with a lock
                // and carry on with the current row: the owner may have approved or rejected the tool
                // in between, and the "edited by a non-owner → pending" rule must start from that state.
                // (Otherwise the reset is a no-op on a stale `pending`, Eloquent sees nothing dirty,
                // and an approval survives an edit the owner never saw.)
                $current = Tool::query()->lockForUpdate()->findOrFail($tool->getKey());
                $tool->setRawAttributes($current->getAttributes(), true);

                $oldStatus = $tool->status;

                $tool->fill($this->toolAttributes($validated));
                $changed = array_keys($tool->getDirty()); // only the form fields: the status is not fillable

                $changed = [...$changed, ...$this->syncRelations($tool, $validated)];

                $removedPaths = $this->removeImages($tool, $validated['remove_image_ids'] ?? []);
                $newImages = $request->file('images') ?? [];
                $this->storeImages($tool, $newImages, $storedPaths);

                if ($removedPaths !== [] || $newImages !== []) {
                    $changed[] = 'images';
                }

                if ($changed !== []) {
                    $tool->resetReviewAfterEditBy($request->user());
                    // A change that touched only relations or images leaves the model clean (on a
                    // pending tool the reset sets what is already there), so no UPDATE would run and
                    // `updated_at`, the version the owner's approve is checked against, would not move.
                    $tool->updateTimestamps();
                    $tool->save();

                    $audit->log(AuditAction::ToolUpdated, $tool, [
                        'changed' => $changed,
                        'status' => ['old' => $oldStatus->value, 'new' => $tool->status->value],
                    ]);
                    $cache->forgetToolCaches();
                }

                return $removedPaths;
            });
        });

        // Only after the commit: if the transaction had failed, the old files must still exist.
        Storage::disk('public')->delete($removedPaths);

        return $this->resourceFor($tool, $request->user());
    }

    public function destroy(Tool $tool, AuditLogger $audit, CacheInvalidator $cache): Response
    {
        DB::transaction(function () use ($tool, $audit, $cache): void {
            // Logged first: the row keeps the name as `subject_label` once the tool is gone.
            $audit->log(AuditAction::ToolDeleted, $tool, ['status' => $tool->status->value]);

            $tool->delete(); // image rows go with it (cascade)
            $cache->forgetToolCaches();
        });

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
     * Returns the names of the relations that really changed (`categories`, `roles`, `tags`),
     * so the caller can tell a real edit from saving the form untouched.
     *
     * @param  array<string, mixed>  $validated
     * @return list<string>
     */
    private function syncRelations(Tool $tool, array $validated): array
    {
        $changed = [];

        $categories = $tool->categories()->sync($validated['category_ids']);

        if ($categories['attached'] !== [] || $categories['detached'] !== []) {
            $changed[] = 'categories';
        }

        $currentRoles = $tool->roles()->get()->map(fn ($toolRole): string => $toolRole->role->value)->sort()->values()->all();
        $newRoles = collect($validated['roles'])->sort()->values()->all();

        if ($currentRoles !== $newRoles) {
            // ToolRole has no primary key, so replace the rows with query-level calls.
            $tool->roles()->delete();
            $tool->roles()->createMany(array_map(
                fn (string $role): array => ['role' => Role::from($role)],
                $validated['roles'],
            ));

            $changed[] = 'roles';
        }

        $tags = $tool->tags()->sync(array_map(
            fn (string $name): int => $this->tagFor($name)->id,
            $validated['tags'] ?? [],
        ));

        if ($tags['attached'] !== [] || $tags['detached'] !== []) {
            $changed[] = 'tags';
        }

        return $changed;
    }

    /**
     * The tag for a submitted name: matched by slug ("claude" reuses "Claude"), else by exact name, else created.
     *
     * The name lookup covers a stored tag whose name matches but whose slug differs: creating one would hit
     * the unique name, and answering with an error would confirm that a tag exists even when it only sits on
     * hidden tools (security review of Day 5 Stage 2b, L1). Reusing it reveals nothing.
     */
    private function tagFor(string $name): Tag
    {
        $slug = Str::slug($name);

        return Tag::query()->where('slug', $slug)->first()
            ?? Tag::query()->where('name', $name)->first()
            ?? Tag::firstOrCreate(['slug' => $slug], ['name' => $name]);
    }

    private function resourceFor(Tool $tool, User $viewer): ToolResource
    {
        return new ToolResource(
            $tool->load(['creator', 'categories', 'tags', 'roles', 'images'])->loadRatingSummaryFor($viewer),
        );
    }
}
