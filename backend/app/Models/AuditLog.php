<?php

namespace App\Models;

use App\Enums\AuditAction;
use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * One line of the audit log. Written only through `App\Services\AuditLogger`.
 *
 * Append-only at the Eloquent level: updating or deleting a loaded model throws. A raw
 * query-builder call (`AuditLog::query()->delete()`, `DB::table(...)`) bypasses this guard;
 * database-level protection is out of scope (see docs/decisions.md).
 */
#[Fillable(['user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'metadata', 'ip', 'user_agent'])]
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    /** There is only `created_at`. */
    const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Audit log rows are append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('Audit log rows are append-only and cannot be deleted.');
        });
    }

    /**
     * Who did it (null for events without a user, or once the user is removed).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * What it was done to. Null once the subject is deleted: `subject_label` keeps its name.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
