<?php

namespace Tests\Feature\Policies;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvidesRoles;
use Tests\TestCase;

class UserPolicyTest extends TestCase
{
    use LazilyRefreshDatabase;
    use ProvidesRoles;

    public function test_the_owner_can_view_the_user_list(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();

        $this->assertTrue($owner->can('viewAny', User::class));
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_other_roles_cannot_view_the_user_list(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();

        $this->assertFalse($user->can('viewAny', User::class));
    }
}
