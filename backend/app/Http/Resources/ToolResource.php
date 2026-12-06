<?php

namespace App\Http\Resources;

use App\Models\Tool;
use Illuminate\Http\Request;

/**
 * The full tool (detail page and write responses). Expects `creator`, `categories`,
 * `tags`, `roles` and `images` to be eager-loaded.
 *
 * `can` (`update`, `delete`, `review`) is computed from `ToolPolicy` for the current user, so the
 * frontend does not duplicate the rules (the backend still enforces them).
 *
 * @mixin Tool
 */
class ToolResource extends ToolListResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::toArray($request),
            'url' => $this->url,
            'documentation_url' => $this->documentation_url,
            'usage' => $this->usage,
            'examples' => $this->examples,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'images' => ToolImageResource::collection($this->whenLoaded('images')),
            'can' => [
                'update' => $user?->can('update', $this->resource) ?? false,
                'delete' => $user?->can('delete', $this->resource) ?? false,
                // Approve or reject (`ToolPolicy::review`, owner only). The tool page shows „Одобри“ /
                // „Откажи“ by this flag; the admin API still decides on its own.
                'review' => $user?->can('review', $this->resource) ?? false,
            ],
            'updated_at' => $this->updated_at,
        ];
    }
}
