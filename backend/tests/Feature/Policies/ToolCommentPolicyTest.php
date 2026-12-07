<?php

namespace Tests\Feature\Policies;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\Tool;
use App\Models\ToolComment;
use App\Models\User;
use App\Policies\ToolCommentPolicy;
use App\Policies\ToolPolicy;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * `ToolPolicy::rate` / `comment` and `ToolCommentPolicy` (Day 5, D3 and D4): who may rate, comment, edit and delete.
 */
class ToolCommentPolicyTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    #[DataProvider('allRoles')]
    public function test_a_user_may_rate_any_visible_tool_but_their_own(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        $others = $this->toolWithStatus(ToolStatus::Approved);
        $own = $this->toolWithStatus(ToolStatus::Approved, $user);

        $this->assertTrue($user->can('rate', $others));
        $this->assertFalse($user->can('rate', $own));
        $this->assertSame(
            'Не можеш да оценяваш собствения си инструмент.',
            Gate::forUser($user)->inspect('rate', $own)->message(),
        );
    }

    #[DataProvider('allRoles')]
    public function test_a_user_may_comment_on_any_visible_tool_their_own_included(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();

        $this->assertTrue($user->can('comment', $this->toolWithStatus(ToolStatus::Approved)));
        $this->assertTrue($user->can('comment', $this->toolWithStatus(ToolStatus::Approved, $user)));
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_nobody_but_the_owner_and_the_author_can_rate_or_comment_on_a_tool_that_is_not_approved(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        $hidden = $this->toolWithStatus(ToolStatus::Pending);

        $this->assertFalse($user->can('rate', $hidden));
        $this->assertFalse($user->can('comment', $hidden));
    }

    #[DataProvider('allRoles')]
    public function test_only_the_author_may_edit_a_comment_not_even_the_owner(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        $own = ToolComment::factory()->for($user, 'author')->create();
        $someoneElses = ToolComment::factory()->create();
        $orphan = ToolComment::factory()->withoutAuthor()->create();

        $this->assertTrue($user->can('update', $own));
        $this->assertFalse($user->can('update', $someoneElses));
        $this->assertFalse($user->can('update', $orphan));
    }

    #[DataProvider('allRoles')]
    public function test_the_author_and_the_owner_may_delete_a_comment_nobody_else(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        $own = ToolComment::factory()->for($user, 'author')->create();
        $someoneElses = ToolComment::factory()->create();
        $orphan = ToolComment::factory()->withoutAuthor()->create();

        $this->assertTrue($user->can('delete', $own));
        $this->assertSame($role === Role::Owner, $user->can('delete', $someoneElses));
        $this->assertSame($role === Role::Owner, $user->can('delete', $orphan), 'only the owner can remove a comment nobody wrote any more');
    }

    public function test_the_policy_itself_refuses_a_comment_on_a_tool_the_user_cannot_see(): void
    {
        // Second line of defence behind the `{comment}` binding (security review of Stage 4a, L2): the author of a
        // comment on a tool that went back to review can neither edit nor delete it, and `can` says so.
        $author = User::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved);
        $comment = ToolComment::factory()->for($tool)->for($author, 'author')->create();

        $this->assertTrue($author->can('update', $comment));
        $this->assertTrue($author->can('delete', $comment));

        $tool->forceFill(['status' => ToolStatus::Pending])->save();
        $comment = $comment->fresh();

        $this->assertFalse($author->can('update', $comment));
        $this->assertFalse($author->can('delete', $comment));
        // The owner sees every tool, so moderation stays possible.
        $this->assertTrue(User::factory()->withRole(Role::Owner)->create()->can('delete', $comment));
    }

    public function test_the_policy_is_found_for_the_model(): void
    {
        $this->assertInstanceOf(ToolCommentPolicy::class, Gate::getPolicyFor(ToolComment::class));
        $this->assertInstanceOf(ToolPolicy::class, Gate::getPolicyFor(Tool::class));
    }
}
