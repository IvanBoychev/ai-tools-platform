<?php

namespace App\Http\Controllers;

use App\Http\Resources\TagResource;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TagController extends Controller
{
    /**
     * Tags by name, for the filter dropdown. Tags are created through tools, not here.
     *
     * Only tags of tools the user may see: a tag that exists only on someone else's pending
     * or rejected tool would reveal that tool. Tags on no tool at all are left out too
     * (filtering by them could only return nothing).
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        return TagResource::collection(
            Tag::query()
                ->whereHas('tools', fn ($tools) => $tools->visibleTo($request->user()))
                ->orderBy('name')
                ->get(),
        );
    }
}
