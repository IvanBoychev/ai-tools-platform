<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\Tool;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A tool as a card in the list: no `usage`/`examples`, no creator, no tags, first image only.
 * Expects `categories`, `roles` and `images` to be eager-loaded, and the rating summary attributes
 * (`Tool::withRatingSummary()` for a list, `loadRatingSummaryFor()` for one tool).
 *
 * @mixin Tool
 */
class ToolListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            // First screenshot only (the card thumbnail); `images` on the detail has all of them.
            'image' => $this->whenLoaded('images', fn () => $this->images->isEmpty() ? null : new ToolImageResource($this->images->first())),
            'categories' => CategoryResource::collection($this->whenLoaded('categories')),
            'roles' => RoleResource::collection($this->whenLoaded('roles', fn () => $this->orderedRoles())),
            'created_at' => $this->created_at,
            // `{ average, count, mine }`. `null` while the tool is not approved: its ratings are kept but
            // neither shown nor accepted until it is approved again (Day 5, D3).
            'rating' => $this->status === ToolStatus::Approved ? new RatingSummaryResource($this->resource) : null,
            // Only for the author and the owner. For everyone else the keys are not there at all.
            // (`can` runs the policy: `can()` is false for a guest, who never gets here anyway.)
            $this->mergeWhen($request->user()?->can('viewReview', $this->resource) ?? false, fn (): array => [
                'status' => [
                    'value' => $this->status->value,
                    'label' => $this->status->label(),
                ],
                'rejection_reason' => $this->rejection_reason,
                'reviewed_at' => $this->reviewed_at,
            ]),
        ];
    }

    /**
     * The tool's roles in the order of the enum (the database returns them alphabetically).
     *
     * @return list<Role>
     */
    protected function orderedRoles(): array
    {
        $roles = $this->roles->pluck('role');

        return array_values(array_filter(Role::cases(), fn (Role $role) => $roles->contains($role)));
    }
}
