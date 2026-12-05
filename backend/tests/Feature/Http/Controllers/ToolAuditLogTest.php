<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use RuntimeException;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * Tool writes leave one audit row each (Day 4, D7), written in the same transaction.
 */
class ToolAuditLogTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    public function test_creating_a_tool_writes_one_row_with_the_actor_the_request_and_the_status(): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();

        $this->actingAs($user)
            ->withHeader('User-Agent', 'AuditProbe/1.0')
            ->post('/api/tools', $this->validToolPayload(), ['Accept' => 'application/json'])
            ->assertCreated();

        $tool = Tool::where('name', 'Some New Tool')->sole();
        $row = AuditLog::sole();
        $this->assertSame(AuditAction::ToolCreated, $row->action);
        $this->assertSame($user->id, $row->user_id);
        $this->assertSame(Tool::class, $row->subject_type);
        $this->assertSame($tool->id, $row->subject_id);
        $this->assertSame('Some New Tool', $row->subject_label);
        $this->assertSame(['status' => 'pending'], $row->metadata);
        $this->assertSame('127.0.0.1', $row->ip);
        $this->assertSame('AuditProbe/1.0', $row->user_agent);
        $this->assertNotNull($row->created_at);
    }

    public function test_updating_logs_the_changed_names_and_the_status_change_but_no_values(): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $author);
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->categories()->attach(Category::factory()->create());

        $this->putTool($author, $tool, [
            ...$this->unchangedPayload($tool),
            'name' => 'Brand New Name',
            'url' => 'https://secret-host.example/private/path',
            'roles' => ['backend', 'qa'],
        ])->assertOk();

        $row = AuditLog::where('action', AuditAction::ToolUpdated)->sole();
        $this->assertSame($author->id, $row->user_id);
        $this->assertSame($tool->id, $row->subject_id);
        $this->assertSame('Brand New Name', $row->subject_label);
        $this->assertEqualsCanonicalizing(['name', 'url', 'roles'], $row->metadata['changed']);
        // assertEquals: MySQL's JSON column reorders object keys, so key order must not matter.
        $this->assertEquals(['old' => 'approved', 'new' => 'pending'], $row->metadata['status']);
        $encoded = json_encode($row->metadata);
        $this->assertStringNotContainsString('Brand New Name', $encoded);
        $this->assertStringNotContainsString('secret-host', $encoded);
    }

    public function test_an_owners_update_logs_an_unchanged_status(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = $this->toolWithStatus(ToolStatus::Rejected);
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->categories()->attach(Category::factory()->create());

        $this->putTool($owner, $tool, [...$this->unchangedPayload($tool), 'description' => 'A better description.'])->assertOk();

        $row = AuditLog::where('action', AuditAction::ToolUpdated)->sole();
        $this->assertSame($owner->id, $row->user_id);
        $this->assertSame(['description'], $row->metadata['changed']);
        $this->assertEquals(['old' => 'rejected', 'new' => 'rejected'], $row->metadata['status']);
    }

    public function test_deleting_logs_the_name_and_the_row_outlives_the_tool(): void
    {
        $author = User::factory()->withRole(Role::Pm)->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending, $author, ['name' => 'Short Lived']);

        $this->actingAs($author)->deleteJson("/api/tools/{$tool->id}")->assertNoContent();

        $this->assertModelMissing($tool);
        $row = AuditLog::sole();
        $this->assertSame(AuditAction::ToolDeleted, $row->action);
        $this->assertSame($author->id, $row->user_id);
        $this->assertSame($tool->id, $row->subject_id);
        $this->assertSame('Short Lived', $row->subject_label);
        $this->assertSame(['status' => 'pending'], $row->metadata);
        $this->assertNull($row->subject);
    }

    public function test_requests_that_change_nothing_write_no_row(): void
    {
        $member = User::factory()->withRole(Role::Backend)->create();
        $visibleToAll = $this->toolWithStatus(ToolStatus::Approved);
        $hidden = $this->toolWithStatus(ToolStatus::Pending);
        $mine = $this->toolWithStatus(ToolStatus::Approved, $member);

        $this->putTool($member, $visibleToAll, $this->validToolPayload())->assertForbidden(); // not allowed
        $this->actingAs($member)->deleteJson("/api/tools/{$visibleToAll->id}")->assertForbidden();
        $this->putTool($member, $hidden, $this->validToolPayload())->assertNotFound(); // not visible
        $this->actingAs($member)->deleteJson("/api/tools/{$hidden->id}")->assertNotFound();
        $this->putTool($member, $mine, $this->validToolPayload(['name' => null]))->assertUnprocessable(); // invalid
        $this->postTool($member, $this->validToolPayload(['name' => null]))->assertUnprocessable();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_a_failure_while_writing_the_row_rolls_the_whole_create_back(): void
    {
        AuditLog::creating(function (): void {
            throw new RuntimeException('Simulated audit failure.');
        });

        $this->postTool(User::factory()->create(), $this->validToolPayload())->assertStatus(500);

        $this->assertDatabaseCount('tools', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_a_failure_while_writing_the_row_rolls_the_update_and_the_delete_back(): void
    {
        $author = User::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $author, ['name' => 'Before']);
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->categories()->attach(Category::factory()->create());
        AuditLog::creating(function (): void {
            throw new RuntimeException('Simulated audit failure.');
        });

        $this->putTool($author, $tool, [...$this->unchangedPayload($tool), 'name' => 'After'])->assertStatus(500);
        $this->actingAs($author)->deleteJson("/api/tools/{$tool->id}")->assertStatus(500);

        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'Before', 'status' => 'approved']);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
