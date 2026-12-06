<?php

namespace App\Http\Controllers;

use App\Http\Resources\TagResource;
use App\Models\Tag;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TagController extends Controller
{
    /**
     * Tags by name, for the filter dropdown. Tags are created through tools, not here.
     *
     * Only tags of approved tools, the same for everyone (they feed the catalogue filter, which is
     * approved-only): a tag that exists only on a pending or rejected tool would reveal that tool.
     * Tags on no tool at all are left out too (filtering by them could only return nothing).
     */
    public function __invoke(): AnonymousResourceCollection
    {
        return TagResource::collection(
            Tag::query()
                ->whereHas('tools', fn ($tools) => $tools->approved())
                ->orderBy('name')
                ->get(),
        );
    }
}
