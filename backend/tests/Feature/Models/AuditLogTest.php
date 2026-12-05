<?php

namespace Tests\Feature\Models;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_row_cannot_be_updated(): void
    {
        $row = AuditLog::factory()->create(['ip' => '10.0.0.1']);

        $this->assertThrows(
            fn () => $row->update(['ip' => '10.9.9.9']),
            LogicException::class,
            'Audit log rows are append-only and cannot be updated.',
        );

        $this->assertSame('10.0.0.1', $row->fresh()->ip);
    }

    public function test_a_row_cannot_be_deleted(): void
    {
        $row = AuditLog::factory()->create();

        $this->assertThrows(
            fn () => $row->delete(),
            LogicException::class,
            'Audit log rows are append-only and cannot be deleted.',
        );

        $this->assertModelExists($row);
    }

    public function test_a_row_has_no_updated_at(): void
    {
        $row = AuditLog::factory()->create();

        $this->assertNotNull($row->created_at);
        $this->assertNull($row->updated_at);
        $this->assertFalse(Schema::hasColumn('audit_logs', 'updated_at'));
    }

    public function test_the_row_stays_with_no_user_when_the_user_is_removed(): void
    {
        $user = User::factory()->create();
        $row = AuditLog::factory()->for($user)->create();

        $user->delete();

        $this->assertNull($row->fresh()->user_id);
    }

    public function test_the_row_stays_when_its_subject_is_deleted(): void
    {
        $tool = Tool::factory()->create(['name' => 'Gone Soon']);
        $row = AuditLog::factory()->create([
            'action' => AuditAction::ToolDeleted,
            'subject_type' => Tool::class,
            'subject_id' => $tool->id,
            'subject_label' => 'Gone Soon',
        ]);

        $tool->delete();

        $row = $row->fresh();
        $this->assertSame('Gone Soon', $row->subject_label);
        $this->assertSame($tool->id, $row->subject_id);
        $this->assertNull($row->subject);
    }

    public function test_the_action_and_metadata_are_cast(): void
    {
        $row = AuditLog::factory()->create(['action' => AuditAction::ToolUpdated, 'metadata' => ['changed' => ['name']]]);

        $row = $row->fresh();

        $this->assertSame(AuditAction::ToolUpdated, $row->action);
        $this->assertSame(['changed' => ['name']], $row->metadata);
    }
}
