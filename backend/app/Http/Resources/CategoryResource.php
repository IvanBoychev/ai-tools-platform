<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `tools_count` is only present when the query used `withCount('tools')`.
 *
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, slug: string, tools_count?: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'tools_count' => $this->whenCounted('tools'),
        ];
    }
}
