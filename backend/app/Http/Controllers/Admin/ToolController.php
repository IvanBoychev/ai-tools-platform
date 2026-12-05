<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminToolIndexRequest;
use App\Http\Resources\AdminToolResource;
use App\Models\Tool;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Access is the `role:owner` route group (the owner may see every tool, so no `visibleTo()` here).
 */
class ToolController extends Controller
{
    private const PER_PAGE = 20;

    /**
     * All tools in every status, most recently changed first (a tool an author edited goes back to
     * the top). Filters combine with AND and take one value each; `role` is the author's role.
     */
    public function index(AdminToolIndexRequest $request): AnonymousResourceCollection
    {
        $status = $request->validated('status');
        $category = $request->validated('category');
        $role = $request->validated('role');
        $search = $request->validated('q');

        $tools = Tool::query()
            ->with(['creator', 'reviewer', 'categories'])
            ->when($status !== null, fn ($query) => $query->where('tools.status', $status))
            ->when($category !== null, fn ($query) => $query->inCategory($category))
            ->when($role !== null, fn ($query) => $query->authoredByRole(Role::from($role)))
            ->when($search !== null, fn ($query) => $query->nameContains($search))
            ->orderByDesc('updated_at')
            ->orderByDesc('id') // stable order when timestamps are equal
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return AdminToolResource::collection($tools);
    }
}
