<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public representation of the logged-in user. Explicit whitelist on purpose:
 * never return the whole model (two-factor secrets, tokens and hashes live on it).
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Flat JSON (no "data" wrapper): the frontend reads `role.label` directly.
     */
    public static $wrap = null;

    /**
     * Transform the resource into an array.
     *
     * @return array{id: int, name: string, email: string, role: array{value: string, label: string}}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => [
                'value' => $this->role->value,
                'label' => $this->role->label(),
            ],
        ];
    }
}
