<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\CacheInvalidator;
use App\Support\CacheKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    /**
     * All categories by name, each with the number of approved tools in it. The count is the
     * same for every user (pending and rejected tools are never counted), so it cannot leak
     * a hidden tool and is cached for everyone. The cached value is the finished JSON array
     * (models cannot be cached, see `CacheKeys`); it is forgotten after every tool or category change.
     */
    public function index(): JsonResponse
    {
        $categories = Cache::remember(CacheKeys::CATEGORIES_WITH_COUNTS, CacheKeys::TTL_SECONDS, function (): array {
            $query = Category::query()->withCount(['tools' => fn ($tools) => $tools->approved()])->orderBy('name');

            return CategoryResource::collection($query->get())->resolve();
        });

        return response()->json($categories);
    }

    /**
     * Any logged-in user can add a category (the form creates them inline).
     */
    public function store(StoreCategoryRequest $request, CacheInvalidator $cache): JsonResponse
    {
        $name = $request->validated('name');

        $category = Category::create(['name' => $name, 'slug' => Str::slug($name)])
            ->loadCount(['tools' => fn ($tools) => $tools->approved()]);
        $cache->forgetCategoryCaches();

        return (new CategoryResource($category))->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
