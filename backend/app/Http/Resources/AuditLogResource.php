<?php

namespace App\Http\Resources;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One audit log row for the owner. Expects `user` to be eager-loaded. `metadata` holds names and
 * statuses only (never values or secrets, see `AuditLogger`), so it is returned as stored.
 *
 * @mixin AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action->value,
            // Null once the user is removed (or for events without a user, like a failed login).
            'user' => $this->whenLoaded('user', fn () => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            // The subject may be gone: `label` is the name written at the time.
            'subject' => $this->subject_type === null ? null : [
                'type' => Str::snake(class_basename($this->subject_type)),
                'id' => $this->subject_id,
                'label' => $this->subject_label,
            ],
            'metadata' => $this->metadata,
            'ip' => $this->ip,
            'user_agent' => $this->user_agent,
            'created_at' => $this->created_at,
        ];
    }
}
