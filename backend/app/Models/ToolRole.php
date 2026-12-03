<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\ToolRoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of `tool_roles`: a tool is recommended for a role.
 *
 * The table's primary key is composite (tool_id, role), which Eloquent does not support,
 * so the model has no key: reading and `$tool->roles()->create()` work, while changing or
 * deleting a single instance throws. Change roles with query-level calls instead,
 * e.g. `$tool->roles()->delete()`. `tool_id` is not mass-assignable; use the relation.
 */
#[Table(key: false, incrementing: false, timestamps: false)]
#[Fillable(['role'])]
class ToolRole extends Model
{
    /** @use HasFactory<ToolRoleFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
        ];
    }

    /**
     * @return BelongsTo<Tool, $this>
     */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }
}
