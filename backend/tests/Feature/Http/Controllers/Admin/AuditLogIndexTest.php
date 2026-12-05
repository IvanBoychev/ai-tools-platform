<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditLogIndexTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->withRole(Role::Owner)->create();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<int>
     */
    private function listedIds(array $query = []): array
    {
        $response = $this->actingAs($this->owner)->getJson('/api/admin/audit-logs?'.http_build_query($query));

        $response->assertOk();

        return $response->json('data.*.id');
    }

    public function test_it_lists_newest_first_with_the_id_as_a_tie_breaker(): void
    {
        $old = AuditLog::factory()->create();
        $this->travel(1)->hour();
        $sameTimeA = AuditLog::factory()->create();
        $sameTimeB = AuditLog::factory()->create();

        $this->assertSame([$sameTimeB->id, $sameTimeA->id, $old->id], $this->listedIds());
    }

    public function test_a_row_has_the_documented_shape(): void
    {
        $actor = User::factory()->withRole(Role::Qa)->create();
        $tool = Tool::factory()->create(['name' => 'Audited']);
        AuditLog::factory()->create([
            'user_id' => $actor->id,
            'action' => AuditAction::ToolUpdated,
            'subject_type' => $tool->getMorphClass(),
            'subject_id' => $tool->id,
            'subject_label' => 'Audited',
            'metadata' => ['changed' => ['name']],
            'ip' => '10.0.0.7',
            'user_agent' => 'Probe/1.0',
        ]);

        $row = $this->actingAs($this->owner)->getJson('/api/admin/audit-logs')->assertOk()->json('data.0');

        $this->assertEqualsCanonicalizing(['id', 'action', 'user', 'subject', 'metadata', 'ip', 'user_agent', 'created_at'], array_keys($row));
        $this->assertSame('tool.updated', $row['action']);
        $this->assertSame(['id' => $actor->id, 'name' => $actor->name], $row['user']);
        $this->assertSame(['type' => 'tool', 'id' => $tool->id, 'label' => 'Audited'], $row['subject']);
        $this->assertSame(['changed' => ['name']], $row['metadata']);
        $this->assertSame('10.0.0.7', $row['ip']);
        $this->assertStringNotContainsString($actor->email, json_encode($row));
    }

    public function test_an_event_without_a_user_or_subject_has_nulls(): void
    {
        AuditLog::factory()->withoutUser()->create();

        $row = $this->actingAs($this->owner)->getJson('/api/admin/audit-logs')->json('data.0');

        $this->assertNull($row['user']);
        $this->assertNull($row['subject']);
    }

    public function test_the_subject_label_outlives_a_deleted_tool_and_the_user_can_be_gone(): void
    {
        $actor = User::factory()->create();
        $tool = Tool::factory()->create();
        AuditLog::factory()->create([
            'user_id' => $actor->id,
            'action' => AuditAction::ToolDeleted,
            'subject_type' => $tool->getMorphClass(),
            'subject_id' => $tool->id,
            'subject_label' => 'Gone Tool',
        ]);
        $tool->delete();
        $actor->delete(); // `user_id` is nulled by the foreign key

        $row = $this->actingAs($this->owner)->getJson('/api/admin/audit-logs')->assertOk()->json('data.0');

        $this->assertNull($row['user']);
        $this->assertSame('Gone Tool', $row['subject']['label']);
    }

    public function test_the_action_filter_matches_a_prefix_or_one_exact_action(): void
    {
        $created = AuditLog::factory()->create(['action' => AuditAction::ToolCreated]);
        $approved = AuditLog::factory()->create(['action' => AuditAction::ToolApproved]);
        $rejected = AuditLog::factory()->create(['action' => AuditAction::ToolRejected]);

        $this->assertEqualsCanonicalizing([$created->id, $approved->id, $rejected->id], $this->listedIds(['action' => 'tool.']));
        $this->assertSame([$approved->id], $this->listedIds(['action' => 'tool.approved']));
        $this->assertSame([$rejected->id], $this->listedIds(['action' => 'tool.re']));
    }

    public function test_an_unknown_or_wildcard_prefix_matches_nothing(): void
    {
        AuditLog::factory()->count(2)->create(['action' => AuditAction::ToolCreated]);

        $this->assertSame([], $this->listedIds(['action' => 'auth.']));
        $this->assertSame([], $this->listedIds(['action' => 'nothing']));
        // `%` and `_` are plain characters in a prefix, not LIKE wildcards.
        $this->assertSame([], $this->listedIds(['action' => '%']));
        $this->assertSame([], $this->listedIds(['action' => 't_ol.']));
    }

    public function test_the_user_filter(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $byAlice = AuditLog::factory()->create(['user_id' => $alice->id]);
        AuditLog::factory()->create(['user_id' => $bob->id]);
        AuditLog::factory()->withoutUser()->create();

        $this->assertSame([$byAlice->id], $this->listedIds(['user' => $alice->id]));
    }

    public function test_from_and_to_are_inclusive_whole_days(): void
    {
        $this->travelTo(now()->setDate(2026, 3, 9)->setTime(23, 59, 59));
        $beforeRange = AuditLog::factory()->create();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(0, 0, 0));
        $startOfFrom = AuditLog::factory()->create();
        $this->travelTo(now()->setDate(2026, 3, 11)->setTime(23, 59, 59));
        $endOfTo = AuditLog::factory()->create();
        $this->travelTo(now()->setDate(2026, 3, 12)->setTime(0, 0, 0));
        $afterRange = AuditLog::factory()->create();

        $this->assertEqualsCanonicalizing([$startOfFrom->id, $endOfTo->id], $this->listedIds(['from' => '2026-03-10', 'to' => '2026-03-11']));
        $this->assertEqualsCanonicalizing([$startOfFrom->id, $endOfTo->id, $afterRange->id], $this->listedIds(['from' => '2026-03-10']));
        $this->assertEqualsCanonicalizing([$beforeRange->id, $startOfFrom->id, $endOfTo->id], $this->listedIds(['to' => '2026-03-11']));
        $this->assertSame([$startOfFrom->id], $this->listedIds(['from' => '2026-03-10', 'to' => '2026-03-10']));
    }

    public function test_filters_combine_with_and(): void
    {
        $alice = User::factory()->create();
        $match = AuditLog::factory()->create(['user_id' => $alice->id, 'action' => AuditAction::ToolApproved]);
        AuditLog::factory()->create(['user_id' => $alice->id, 'action' => AuditAction::ToolCreated]);
        AuditLog::factory()->create(['action' => AuditAction::ToolApproved]);

        $this->assertSame([$match->id], $this->listedIds(['action' => 'tool.approved', 'user' => $alice->id]));
    }

    public function test_it_is_paginated_by_25_and_filters_survive_in_the_links(): void
    {
        AuditLog::factory()->count(26)->create(['action' => AuditAction::ToolCreated]);

        $first = $this->actingAs($this->owner)->getJson('/api/admin/audit-logs?action=tool.');
        $second = $this->actingAs($this->owner)->getJson('/api/admin/audit-logs?action=tool.&page=2');

        $first->assertOk()->assertJsonCount(25, 'data')->assertJsonStructure(['data', 'links', 'meta']);
        $this->assertStringContainsString('action=tool.', $first->json('links.next'));
        $second->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_it_does_not_run_a_query_per_row(): void
    {
        AuditLog::factory()->count(15)->create();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->actingAs($this->owner)->getJson('/api/admin/audit-logs')->assertOk();

        $this->assertLessThan(8, $queries);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidFilters(): array
    {
        return [
            'bad from' => ['from', '10.03.2026'],
            'impossible date' => ['from', '2026-13-45'],
            'bad to' => ['to', 'yesterday'],
            'user not a number' => ['user', 'abc'],
            'user zero' => ['user', '0'],
            'action too long' => ['action', 'x.xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'],
            'page zero' => ['page', '0'],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_give_a_422_for_that_field(string $field, string $value): void
    {
        $this->actingAs($this->owner)->getJson('/api/admin/audit-logs?'.http_build_query([$field => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_to_before_from_is_a_422_with_a_bulgarian_message(): void
    {
        $this->actingAs($this->owner)->getJson('/api/admin/audit-logs?from=2026-03-10&to=2026-03-09')
            ->assertUnprocessable()
            ->assertJsonPath('errors.to.0', 'Полето „До дата“ трябва да е същата или по-късна дата от „От дата“.');
    }

    public function test_a_bad_date_message_is_in_bulgarian(): void
    {
        $this->actingAs($this->owner)->getJson('/api/admin/audit-logs?from=nope')
            ->assertJsonPath('errors.from.0', 'Полето „От дата“ трябва да е дата във формат ГГГГ-ММ-ДД.');
    }

    public function test_the_endpoint_is_read_only(): void
    {
        $row = AuditLog::factory()->create();

        $this->actingAs($this->owner)->postJson('/api/admin/audit-logs')->assertStatus(405);
        $this->actingAs($this->owner)->deleteJson("/api/admin/audit-logs/{$row->id}")->assertStatus(404);
        $this->assertDatabaseCount('audit_logs', 1);
    }
}
