<?php

namespace App\Http\Resources;

use App\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A role as the frontend needs it: the stable value and the display label.
 * Wraps the enum itself, not a model.
 *
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array{value: string, label: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label(),
        ];
    }
}
