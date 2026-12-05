<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public representation of a user (`GET /api/user` and the owner's `GET /api/users`).
 * Explicit whitelist on purpose:
 * never return the whole model (two-factor secrets, tokens and hashes live on it).
 * The 2FA state is two booleans only: never the secret, the codes or the confirmation time.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{id: int, name: string, email: string, role: array{value: string, label: string}, two_factor_enabled: bool, two_factor_required: bool}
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
            // A confirmed 2FA exists (a started but unconfirmed setup does not count).
            'two_factor_enabled' => $this->hasEnabledTwoFactorAuthentication(),
            // The user must have one (the owner always, everyone under the `all` policy): the UI
            // hides "disable" for them and the API refuses it.
            'two_factor_required' => app(Settings::class)->requiresTwoFactor($this->resource),
        ];
    }
}
