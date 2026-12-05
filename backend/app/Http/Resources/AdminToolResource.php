<?php

namespace App\Http\Resources;

use App\Models\Tool;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A tool as a row of the owner's admin tables and the result of approve/reject. Explicit whitelist:
 * no `usage`/`examples`, no emails. Expects `creator`, `reviewer` and `categories` to be eager-loaded.
 *
 * @mixin Tool
 */
class AdminToolResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'status' => [
                'value' => $this->status->value,
                'label' => $this->status->label(),
            ],
            'rejection_reason' => $this->rejection_reason,
            'reviewed_at' => $this->reviewed_at,
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer === null ? null : [
                'id' => $this->reviewer->id,
                'name' => $this->reviewer->name,
            ]),
            // Null once the author's account is removed.
            'creator' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
                'role' => [
                    'value' => $this->creator->role->value,
                    'label' => $this->creator->role->label(),
                ],
            ]),
            'categories' => CategoryResource::collection($this->whenLoaded('categories')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
