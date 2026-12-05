<?php

namespace Tests\Feature\Policies;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

class ToolPolicyTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    #[DataProvider('allRoles')]
    public function test_every_role_can_browse_view_and_create_tools(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        $tool = Tool::factory()->create();

        $this->assertTrue($user->can('viewAny', Tool::class));
        $this->assertTrue($user->can('view', $tool));
        $this->assertTrue($user->can('create', Tool::class));
    }

    /**
     * Role × status × author or not, with the rule spelled out: the owner and the author see a
     * tool in any status, everyone else only an approved one.
     *
     * @return array<string, array{Role, ToolStatus, bool, bool}>
     */
    public static function viewMatrix(): array
    {
        $cases = [];

        foreach (self::allRoles() as $roleName => [$role]) {
            foreach (ToolStatus::cases() as $status) {
                foreach ([true, false] as $isAuthor) {
                    $expected = $role === Role::Owner || $isAuthor || $status === ToolStatus::Approved;
                    $who = $isAuthor ? 'author' : 'not the author';
                    $cases["{$roleName}, {$who}, {$status->value}"] = [$role, $status, $isAuthor, $expected];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('viewMatrix')]
    public function test_view_follows_the_visibility_rule(Role $role, ToolStatus $status, bool $isAuthor, bool $expected): void
    {
        $user = User::factory()->withRole($role)->create();
        $tool = $this->toolWithStatus($status, $isAuthor ? $user : null);

        $this->assertSame($expected, $user->can('view', $tool));
    }

    #[DataProvider('allRoles')]
    public function test_only_the_author_and_the_owner_may_see_the_review_details(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        $own = $this->toolWithStatus(ToolStatus::Rejected, $user);
        $someoneElses = $this->toolWithStatus(ToolStatus::Rejected);
        $withoutCreator = Tool::factory()->withoutCreator()->rejected()->create();

        $this->assertTrue($user->can('viewReview', $own));
        $this->assertSame($role === Role::Owner, $user->can('viewReview', $someoneElses));
        $this->assertSame($role === Role::Owner, $user->can('viewReview', $withoutCreator));
    }

    #[DataProvider('allRoles')]
    public function test_the_creator_can_update_and_delete_their_tool_whatever_their_role(Role $role): void
    {
        $creator = User::factory()->withRole($role)->create();
        $tool = Tool::factory()->for($creator, 'creator')->create();

        $this->assertTrue($creator->can('update', $tool));
        $this->assertTrue($creator->can('delete', $tool));
    }

    public function test_an_owner_can_update_and_delete_a_tool_created_by_someone_else(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = Tool::factory()->create();

        $this->assertTrue($owner->can('update', $tool));
        $this->assertTrue($owner->can('delete', $tool));
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_other_roles_cannot_update_or_delete_a_tool_created_by_someone_else(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        $tool = Tool::factory()->create();

        $this->assertFalse($user->can('update', $tool));
        $this->assertFalse($user->can('delete', $tool));
    }

    public function test_a_tool_without_a_creator_can_only_be_changed_by_an_owner(): void
    {
        $tool = Tool::factory()->withoutCreator()->create();
        $owner = User::factory()->withRole(Role::Owner)->create();
        $member = User::factory()->withRole(Role::Backend)->create();

        $this->assertTrue($owner->can('update', $tool));
        $this->assertTrue($owner->can('delete', $tool));
        $this->assertFalse($member->can('update', $tool));
        $this->assertFalse($member->can('delete', $tool));
    }
}
