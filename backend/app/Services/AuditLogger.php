<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Writes audit log rows (`docs/specs/day-4-security.md`, D7).
 *
 * Call it inside the same database transaction as the change it records, so a rolled-back
 * change leaves no log row.
 *
 * Never put passwords, TOTP or recovery codes, secrets, session ids or tokens in `$metadata`.
 * Pass field names and statuses, not field values. The one free-text exception is the owner's
 * rejection reason (D7 asks for it): it is written by the owner for the author to read, and the
 * owner should not paste secrets into it (accepted risk, `docs/decisions.md`, Stage 2).
 */
class AuditLogger
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>  $metadata  names, statuses and ids only, never values or secrets
     * @param  User|null  $actor  defaults to the user of the current request
     */
    public function log(AuditAction $action, ?Model $subject = null, array $metadata = [], ?User $actor = null): AuditLog
    {
        $actor ??= $this->request->user();
        $label = $subject?->getAttribute('name');
        $userAgent = $this->request->userAgent();

        return AuditLog::create([
            'user_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'subject_label' => is_string($label) ? Str::limit($label, 255, '') : null,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip' => $this->request->ip(),
            'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 255, ''),
        ]);
    }
}
