<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    /**
     * All categories by name, each with the number of tools in it.
     */
    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            Category::query()->withCount('tools')->orderBy('name')->get(),
        );
    }

    /**
     * Any logged-in user can add a category (the form creates them inline).
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $name = $request->validated('name');

        $category = Category::create(['name' => $name, 'slug' => Str::slug($name)])
            ->loadCount('tools');

        return (new CategoryResource($category))->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
