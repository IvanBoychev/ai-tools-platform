<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\ToolImage;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * Approve and reject (Day 4, D4).
 */
class ToolReviewTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->withRole(Role::Owner)->create();
    }

    /**
     * @return array<string, array{ToolStatus, string, bool}>
     */
    public static function transitions(): array
    {
        return [
            'pending → approve' => [ToolStatus::Pending, 'approve', true],
            'pending → reject' => [ToolStatus::Pending, 'reject', true],
            'rejected → approve' => [ToolStatus::Rejected, 'approve', true],
            'approved → reject (takedown)' => [ToolStatus::Approved, 'reject', true],
            'approved → approve again' => [ToolStatus::Approved, 'approve', false],
            'rejected → reject again' => [ToolStatus::Rejected, 'reject', false],
        ];
    }

    #[DataProvider('transitions')]
    public function test_only_the_allowed_transitions_work(ToolStatus $from, string $action, bool $allowed): void
    {
        $tool = $this->toolWithStatus($from);

        $response = $action === 'approve'
            ? $this->approveTool($this->owner, $tool)
            : $this->rejectTool($this->owner, $tool, ['reason' => 'Нов повод.']);

        if ($allowed) {
            $response->assertOk();
            $this->assertSame($action === 'approve' ? ToolStatus::Approved : ToolStatus::Rejected, $tool->fresh()->status);
            $this->assertSame(1, AuditLog::count());

            return;
        }

        $response->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame($from, $tool->fresh()->status);
        $this->assertSame(0, AuditLog::count(), 'a refused transition writes no audit row');
    }

    public function test_the_same_state_message_is_in_bulgarian(): void
    {
        $approved = $this->toolWithStatus(ToolStatus::Approved);
        $rejected = $this->toolWithStatus(ToolStatus::Rejected);

        $this->approveTool($this->owner, $approved)
            ->assertJsonPath('errors.status.0', 'Инструментът вече е одобрен.');
        $this->rejectTool($this->owner, $rejected, ['reason' => 'x'])
            ->assertJsonPath('errors.status.0', 'Инструментът вече е отказан.');
    }

    public function test_approving_sets_the_review_fields_and_clears_an_old_reason(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Rejected);
        $this->travel(2)->hours();

        $response = $this->approveTool($this->owner, $tool);

        $response->assertOk()
            ->assertJsonPath('status.value', 'approved')
            ->assertJsonPath('status.label', 'Одобрен')
            ->assertJsonPath('rejection_reason', null)
            ->assertJsonPath('reviewer.id', $this->owner->id);
        $fresh = $tool->fresh();
        $this->assertSame($this->owner->id, $fresh->reviewed_by);
        $this->assertNull($fresh->rejection_reason);
        $this->assertEquals(now()->startOfSecond(), $fresh->reviewed_at->startOfSecond());
    }

    public function test_rejecting_stores_the_reason_and_the_reviewer(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);

        $this->rejectTool($this->owner, $tool, ['reason' => 'Дублира съществуващ инструмент.'])
            ->assertOk()
            ->assertJsonPath('status.value', 'rejected')
            ->assertJsonPath('rejection_reason', 'Дублира съществуващ инструмент.')
            ->assertJsonPath('reviewer.name', $this->owner->name);

        $fresh = $tool->fresh();
        $this->assertSame(ToolStatus::Rejected, $fresh->status);
        $this->assertSame($this->owner->id, $fresh->reviewed_by);
        $this->assertNotNull($fresh->reviewed_at);
    }

    public function test_a_review_does_not_change_updated_at(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);
        $updatedAt = $tool->fresh()->updated_at;
        $this->travel(3)->days();

        $this->approveTool($this->owner, $tool)->assertOk();

        $this->assertEquals($updatedAt, $tool->fresh()->updated_at);
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function reasons(): array
    {
        return [
            'missing' => [null, false],
            'empty' => ['', false],
            'only spaces' => ['   ', false],
            'not text' => [['a'], false],
            '500 characters' => [str_repeat('а', 500), true],
            '501 characters' => [str_repeat('а', 501), false],
        ];
    }

    #[DataProvider('reasons')]
    public function test_the_reject_reason_is_required_and_at_most_500_characters(mixed $reason, bool $valid): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);

        $response = $this->rejectTool($this->owner, $tool, ['reason' => $reason]); // null = missing

        if ($valid) {
            $response->assertOk();

            return;
        }

        $response->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_reason_error_is_in_bulgarian(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);

        $this->rejectTool($this->owner, $tool, ['reason' => null])
            ->assertJsonPath('errors.reason.0', 'Полето „Причина“ е задължително.');
    }

    public function test_the_review_fields_cannot_be_forced_through_the_reject_body(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);

        $this->rejectTool($this->owner, $tool, [
            'reason' => 'Причина.',
            'status' => 'approved',
            'reviewed_by' => 999,
        ])->assertOk();

        $fresh = $tool->fresh();
        $this->assertSame(ToolStatus::Rejected, $fresh->status);
        $this->assertSame($this->owner->id, $fresh->reviewed_by);
    }

    public function test_approve_writes_an_audit_row_with_the_status_change_and_no_reason(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending, null, ['name' => 'Reviewed Tool']);

        $this->withHeader('User-Agent', 'ReviewProbe/1.0');
        $this->approveTool($this->owner, $tool)->assertOk();

        $row = AuditLog::sole();
        $this->assertSame(AuditAction::ToolApproved, $row->action);
        $this->assertSame($this->owner->id, $row->user_id);
        $this->assertSame(Tool::class, $row->subject_type);
        $this->assertSame($tool->id, $row->subject_id);
        $this->assertSame('Reviewed Tool', $row->subject_label);
        $this->assertEquals(['status' => ['old' => 'pending', 'new' => 'approved']], $row->metadata);
        $this->assertSame('ReviewProbe/1.0', $row->user_agent);
    }

    public function test_reject_writes_an_audit_row_with_the_reason(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Approved);

        $this->rejectTool($this->owner, $tool, ['reason' => 'Съмнителен източник.'])->assertOk();

        $row = AuditLog::sole();
        $this->assertSame(AuditAction::ToolRejected, $row->action);
        $this->assertSame($this->owner->id, $row->user_id);
        $this->assertEquals(
            ['status' => ['old' => 'approved', 'new' => 'rejected'], 'reason' => 'Съмнителен източник.'],
            $row->metadata,
        );
    }

    public function test_a_failure_while_writing_the_audit_row_rolls_the_review_back(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);
        AuditLog::creating(function (): void {
            throw new \RuntimeException('Simulated audit failure.');
        });

        $this->approveTool($this->owner, $tool)->assertStatus(500);

        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status);
        $this->assertNull($tool->fresh()->reviewed_by);
    }

    public function test_an_approved_tool_becomes_visible_and_a_rejected_one_hidden_again(): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        $viewer = User::factory()->withRole(Role::Qa)->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending, $author);

        $this->actingAs($viewer)->getJson("/api/tools/{$tool->id}")->assertNotFound();

        $this->approveTool($this->owner, $tool)->assertOk();
        $this->actingAs($viewer)->getJson("/api/tools/{$tool->id}")->assertOk();

        $this->rejectTool($this->owner, $tool, ['reason' => 'Сваляне.'])->assertOk();
        $this->actingAs($viewer)->getJson("/api/tools/{$tool->id}")->assertNotFound();
        $this->actingAs($author)->getJson("/api/tools/{$tool->id}")
            ->assertOk()
            ->assertJsonPath('rejection_reason', 'Сваляне.');
    }

    public function test_the_review_does_not_touch_the_tools_content_or_relations(): void
    {
        $category = Category::factory()->create();
        $tool = $this->makeTool(['status' => ToolStatus::Pending, 'name' => 'Keep Me'], [$category], [Role::Qa]);

        $this->approveTool($this->owner, $tool)->assertOk();

        $fresh = $tool->fresh();
        $this->assertSame('Keep Me', $fresh->name);
        $this->assertSame($tool->url, $fresh->url);
        $this->assertSame(1, $fresh->categories()->count());
        $this->assertSame(1, $fresh->roles()->count());
    }

    // --- the version the owner saw (security review M2) ---------------------------------------

    public function test_a_tool_edited_after_the_owner_opened_it_cannot_be_approved_or_rejected(): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending, $author, ['url' => 'https://good.example']);
        $seen = $tool->fresh()->updated_at->toJSON();
        $this->travel(5)->minutes();
        // The author swaps the URL; the tool stays pending, so the queue looks the same.
        $tool->forceFill(['url' => 'https://evil.example'])->save();

        $this->approveTool($this->owner, $tool, ['updated_at' => $seen])
            ->assertConflict()
            ->assertJsonPath('message', 'Инструментът е променен, откакто го отворихте. Прегледайте го отново.');
        $this->rejectTool($this->owner, $tool, ['updated_at' => $seen])->assertConflict();

        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status);
        $this->assertSame(0, AuditLog::count());

        // After looking at the new version, the owner can decide.
        $this->approveTool($this->owner, $tool)->assertOk();
    }

    public function test_an_edit_through_the_api_changes_the_version_and_blocks_the_old_one(): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending, $author);
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->categories()->attach(Category::factory()->create());
        $seen = $tool->fresh()->updated_at->toJSON();
        $this->travel(1)->minute();

        $this->putTool($author, $tool, [...$this->unchangedPayload($tool), 'url' => 'https://evil.example'])->assertOk();

        $this->approveTool($this->owner, $tool, ['updated_at' => $seen])->assertConflict();
        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function relationOnlyEdits(): array
    {
        return [
            'categories' => ['categories'],
            'roles' => ['roles'],
            'tags' => ['tags'],
            'image added' => ['image added'],
            'image removed' => ['image removed'],
        ];
    }

    /**
     * Security review of the whole PR, M1: on a tool that is already pending, an edit that changes
     * only a relation or an image left the model clean (the reset to pending sets what is already
     * there), so no UPDATE ran and `updated_at` did not move. The owner's stale approve then passed.
     */
    #[DataProvider('relationOnlyEdits')]
    public function test_an_edit_that_changes_only_a_relation_or_an_image_still_changes_the_version(string $kind): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending, $author);
        $tool->categories()->attach(Category::factory()->create());
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->tags()->attach(Tag::factory()->create(['name' => 'llm', 'slug' => 'llm']));
        $path = "tools/{$tool->id}/shot.png";
        Storage::disk('public')->put($path, 'file contents');
        $image = ToolImage::factory()->for($tool)->create(['path' => $path, 'original_name' => 'shot.png']);
        $seen = $tool->fresh()->updated_at->toJSON();
        $this->travel(1)->minute();

        $payload = $this->unchangedPayload($tool);
        $payload = match ($kind) {
            'categories' => [...$payload, 'category_ids' => [...$payload['category_ids'], Category::factory()->create()->id]],
            'roles' => [...$payload, 'roles' => ['backend', 'qa']],
            'tags' => [...$payload, 'tags' => [...$payload['tags'], 'brand new']],
            'image added' => [...$payload, 'images' => [UploadedFile::fake()->create('new.png', 10, 'image/png')]],
            'image removed' => [...$payload, 'remove_image_ids' => [$image->id]],
        };

        $this->putTool($author, $tool, $payload)->assertOk();

        $this->assertNotEquals($seen, $tool->fresh()->updated_at->toJSON(), "Change: {$kind}");
        $this->approveTool($this->owner, $tool, ['updated_at' => $seen])->assertConflict();
        $this->rejectTool($this->owner, $tool, ['updated_at' => $seen])->assertConflict();
        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status);
    }

    public function test_a_review_is_accepted_with_the_version_in_any_iso_format_the_api_returned(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);
        $fromList = $this->actingAs($this->owner)->getJson('/api/admin/tools')->json('data.0.updated_at');

        $this->approveTool($this->owner, $tool, ['updated_at' => $fromList])->assertOk();
    }

    public function test_the_version_is_required_and_must_be_a_date(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Pending);

        foreach (['approve' => [], 'reject' => ['reason' => 'x']] as $action => $extra) {
            foreach ([null, '', 'yesterday-ish', ['a']] as $bad) {
                $this->actingAs($this->owner)
                    ->postJson("/api/admin/tools/{$tool->id}/{$action}", [...$extra, 'updated_at' => $bad])
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors('updated_at');
            }
        }

        $this->actingAs($this->owner)->postJson("/api/admin/tools/{$tool->id}/approve")
            ->assertJsonPath('errors.updated_at.0', 'Полето „Последна промяна“ е задължително.');
        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status);
    }

    // --- a concurrent edit must not keep an approval (security review M1) ---------------------

    public function test_an_edit_that_races_with_an_approval_still_sends_the_tool_back_to_pending(): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending, $author);
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->categories()->attach(Category::factory()->create());
        $payload = [...$this->unchangedPayload($tool), 'url' => 'https://swapped.example'];

        // The route binding has already read the tool as `pending`. Just before the update's
        // transaction starts, the owner's approval commits (simulated with a direct write).
        $approvedBehindTheScenes = false;
        DB::beforeStartingTransaction(function () use ($tool, &$approvedBehindTheScenes): void {
            if ($approvedBehindTheScenes) {
                return;
            }
            $approvedBehindTheScenes = true;
            DB::table('tools')->where('id', $tool->id)->update([
                'status' => ToolStatus::Approved->value,
                'reviewed_by' => $this->owner->id,
                'reviewed_at' => now(),
            ]);
        });

        $this->putTool($author, $tool, $payload)->assertOk()->assertJsonPath('status.value', 'pending');

        $fresh = $tool->fresh();
        $this->assertTrue($approvedBehindTheScenes);
        $this->assertSame(ToolStatus::Pending, $fresh->status);
        $this->assertNull($fresh->reviewed_by);
        $this->assertNull($fresh->reviewed_at);
        $this->assertSame('https://swapped.example', $fresh->url);
        $row = AuditLog::where('action', AuditAction::ToolUpdated)->sole();
        $this->assertEquals(['old' => 'approved', 'new' => 'pending'], $row->metadata['status']);
    }

    public function test_an_edit_that_races_with_a_takedown_does_not_wipe_the_rejection_silently(): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $author);
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->categories()->attach(Category::factory()->create());
        $payload = [...$this->unchangedPayload($tool), 'description' => 'Edited meanwhile.'];

        $rejectedBehindTheScenes = false;
        DB::beforeStartingTransaction(function () use ($tool, &$rejectedBehindTheScenes): void {
            if ($rejectedBehindTheScenes) {
                return;
            }
            $rejectedBehindTheScenes = true;
            DB::table('tools')->where('id', $tool->id)->update([
                'status' => ToolStatus::Rejected->value,
                'rejection_reason' => 'Сваляне.',
            ]);
        });

        $this->putTool($author, $tool, $payload)->assertOk();

        // The edit started from the rejected state it found under the lock, and the audit row says so.
        $row = AuditLog::where('action', AuditAction::ToolUpdated)->sole();
        $this->assertEquals(['old' => 'rejected', 'new' => 'pending'], $row->metadata['status']);
        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status);
    }

    public function test_an_unknown_tool_id_is_a_404_for_the_owner(): void
    {
        $this->actingAs($this->owner)->postJson('/api/admin/tools/999999/approve')->assertNotFound();
        $this->actingAs($this->owner)->postJson('/api/admin/tools/999999/reject', ['reason' => 'x'])->assertNotFound();
    }
}
