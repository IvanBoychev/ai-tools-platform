<?php

namespace Tests\Feature\Http\Controllers;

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
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * The status of a tool on create and update (Day 4, D4): a non-owner's tool waits for review,
 * and a real change by a non-owner sends it back there.
 */
class ToolApprovalStatusTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{ToolStatus}>
     */
    public static function everyStatus(): array
    {
        return array_combine(
            array_map(fn (ToolStatus $status): string => $status->value, ToolStatus::cases()),
            array_map(fn (ToolStatus $status): array => [$status], ToolStatus::cases()),
        );
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function realChanges(): array
    {
        return [
            'a text field' => ['field', ['name']],
            'the categories' => ['categories', ['categories']],
            'the roles' => ['roles', ['roles']],
            'the tags' => ['tags', ['tags']],
            'a new screenshot' => ['image added', ['images']],
            'a removed screenshot' => ['image removed', ['images']],
        ];
    }

    /**
     * An approved tool with a category, a role, a tag and a screenshot, written by `$author`.
     *
     * @return array{Tool, ToolImage}
     */
    private function approvedToolWithRelations(User $author, ToolStatus $status = ToolStatus::Approved): array
    {
        $tool = $this->toolWithStatus($status, $author, [
            'documentation_url' => 'https://docs.example.com',
            'examples' => 'An example.',
        ]);
        $tool->categories()->attach(Category::factory()->create());
        $tool->roles()->create(['role' => Role::Backend]);
        $tool->tags()->attach(Tag::factory()->create(['name' => 'llm', 'slug' => 'llm']));
        $path = "tools/{$tool->id}/shot.png";
        Storage::disk('public')->put($path, 'file contents');
        $image = ToolImage::factory()->for($tool)->create(['path' => $path, 'original_name' => 'shot.png']);

        return [$tool, $image];
    }

    #[DataProvider('allRoles')]
    public function test_a_new_tool_is_pending_unless_the_owner_creates_it(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();

        $response = $this->postTool($user, $this->validToolPayload());

        $response->assertCreated();
        $tool = Tool::where('name', 'Some New Tool')->sole();
        if ($role === Role::Owner) {
            $this->assertSame(ToolStatus::Approved, $tool->status);
            $this->assertSame($user->id, $tool->reviewed_by);
            $this->assertNotNull($tool->reviewed_at);
            $response->assertJsonPath('status', ['value' => 'approved', 'label' => 'Одобрен']);
        } else {
            $this->assertSame(ToolStatus::Pending, $tool->status);
            $this->assertNull($tool->reviewed_by);
            $this->assertNull($tool->reviewed_at);
            $response->assertJsonPath('status', ['value' => 'pending', 'label' => 'Чака одобрение']);
        }
        $this->assertNull($tool->rejection_reason);
    }

    #[DataProvider('allRoles')]
    public function test_review_fields_sent_on_create_are_ignored(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        $someoneElse = User::factory()->withRole(Role::Owner)->create();

        // A member tries to approve their own tool, the owner tries to reject theirs.
        $response = $this->postTool($user, $this->validToolPayload([
            'status' => $role === Role::Owner ? 'rejected' : 'approved',
            'reviewed_by' => $someoneElse->id,
            'reviewed_at' => '2020-01-01 00:00:00',
            'rejection_reason' => 'Injected',
        ]));

        $response->assertCreated();
        $tool = Tool::where('name', 'Some New Tool')->sole();
        $this->assertSame($role === Role::Owner ? ToolStatus::Approved : ToolStatus::Pending, $tool->status);
        $this->assertSame($role === Role::Owner ? $user->id : null, $tool->reviewed_by);
        $this->assertNull($tool->rejection_reason);
        $this->assertNotSame('2020-01-01', $tool->reviewed_at?->format('Y-m-d'));
    }

    #[DataProvider('everyStatus')]
    public function test_a_real_edit_by_the_author_sends_the_tool_back_to_review(ToolStatus $status): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        [$tool] = $this->approvedToolWithRelations($author, $status);

        $response = $this->putTool($author, $tool, [...$this->unchangedPayload($tool), 'name' => 'Edited name']);

        $response->assertOk();
        $response->assertJsonPath('status.value', 'pending');
        $response->assertJsonPath('rejection_reason', null);
        $tool->refresh();
        $this->assertSame(ToolStatus::Pending, $tool->status);
        $this->assertNull($tool->reviewed_by);
        $this->assertNull($tool->reviewed_at);
        $this->assertNull($tool->rejection_reason);
    }

    #[DataProvider('everyStatus')]
    public function test_the_owners_edit_keeps_the_status_and_the_review(ToolStatus $status): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $author = User::factory()->withRole(Role::Backend)->create();
        [$tool] = $this->approvedToolWithRelations($author, $status);
        $before = $tool->fresh();

        $response = $this->putTool($owner, $tool, [...$this->unchangedPayload($tool), 'name' => 'Edited by the owner']);

        $response->assertOk();
        $after = $tool->fresh();
        $this->assertSame('Edited by the owner', $after->name);
        $this->assertSame($before->status, $after->status);
        $this->assertSame($before->reviewed_by, $after->reviewed_by);
        $this->assertEquals($before->reviewed_at, $after->reviewed_at);
        $this->assertSame($before->rejection_reason, $after->rejection_reason);
    }

    #[DataProvider('everyStatus')]
    public function test_saving_the_form_untouched_changes_nothing(ToolStatus $status): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        [$tool] = $this->approvedToolWithRelations($author, $status);
        $tool->categories()->attach(Category::factory()->create());
        $tool->roles()->create(['role' => Role::Qa]);
        $tool->tags()->attach(Tag::factory()->create(['name' => 'Second Tag', 'slug' => 'second-tag']));
        $before = $tool->fresh();
        $this->travel(1)->hour();

        // Same values, with the lists in another order: not a change.
        $response = $this->putTool($author, $tool, $this->unchangedPayload($tool));

        $response->assertOk();
        $after = $tool->fresh();
        $this->assertSame($status, $after->status);
        $this->assertSame($before->reviewed_by, $after->reviewed_by);
        $this->assertEquals($before->reviewed_at, $after->reviewed_at);
        $this->assertSame($before->rejection_reason, $after->rejection_reason);
        $this->assertEquals($before->updated_at, $after->updated_at);
        $this->assertSame(2, $after->categories()->count());
        $this->assertSame(2, $after->roles()->count());
        $this->assertSame(2, $after->tags()->count());
        $this->assertSame(1, $after->images()->count());
        $this->assertSame(0, AuditLog::where('action', AuditAction::ToolUpdated)->count(), 'An untouched save writes no audit row.');
    }

    #[DataProvider('realChanges')]
    public function test_each_kind_of_real_change_sends_an_approved_tool_back_to_review(string $kind, array $expectedChanged): void
    {
        $author = User::factory()->withRole(Role::Backend)->create();
        [$tool, $image] = $this->approvedToolWithRelations($author);
        $payload = $this->unchangedPayload($tool);
        $payload = match ($kind) {
            'field' => [...$payload, 'name' => 'Renamed'],
            'categories' => [...$payload, 'category_ids' => [...$payload['category_ids'], Category::factory()->create()->id]],
            'roles' => [...$payload, 'roles' => ['backend', 'qa']],
            'tags' => [...$payload, 'tags' => [...$payload['tags'], 'brand new']],
            'image added' => [...$payload, 'images' => [UploadedFile::fake()->create('new.png', 10, 'image/png')]],
            'image removed' => [...$payload, 'remove_image_ids' => [$image->id]],
        };

        $response = $this->putTool($author, $tool, $payload);

        $response->assertOk();
        $this->assertSame(ToolStatus::Pending, $tool->fresh()->status, "Change: {$kind}");
        $this->assertNull($tool->fresh()->reviewed_at);
        $row = AuditLog::where('action', AuditAction::ToolUpdated)->sole();
        $this->assertSame($expectedChanged, $row->metadata['changed']);
        // assertEquals: MySQL's JSON column reorders object keys, so key order must not matter.
        $this->assertEquals(['old' => 'approved', 'new' => 'pending'], $row->metadata['status']);
    }

    public function test_review_fields_sent_on_update_are_ignored(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $author = User::factory()->withRole(Role::Backend)->create();
        $approved = $this->toolWithStatus(ToolStatus::Approved, $author);
        $rejected = $this->toolWithStatus(ToolStatus::Rejected, $author, ['rejection_reason' => 'Original reason']);
        $injected = ['status' => 'approved', 'reviewed_by' => $author->id, 'reviewed_at' => '2020-01-01 00:00:00', 'rejection_reason' => 'Injected'];

        // The owner cannot reject through the edit form, the author cannot approve through it.
        $this->putTool($owner, $approved, $this->validToolPayload(['name' => 'Owner edit', ...$injected, 'status' => 'rejected']))->assertOk();
        $this->putTool($author, $rejected, $this->validToolPayload(['name' => 'Author edit', ...$injected]))->assertOk();

        $this->assertSame(ToolStatus::Approved, $approved->fresh()->status);
        $this->assertNull($approved->fresh()->rejection_reason);
        $this->assertSame(ToolStatus::Pending, $rejected->fresh()->status);
        $this->assertNull($rejected->fresh()->reviewed_by);
        $this->assertNull($rejected->fresh()->reviewed_at);
        $this->assertNull($rejected->fresh()->rejection_reason);
    }
}
