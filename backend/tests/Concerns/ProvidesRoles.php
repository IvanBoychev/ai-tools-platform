<?php

namespace Tests\Concerns;

use App\Enums\Role;

/**
 * Data providers over the roles, shared by the policy and API tests.
 */
trait ProvidesRoles
{
    /**
     * @return array<string, array{Role}>
     */
    public static function allRoles(): array
    {
        return [
            'owner' => [Role::Owner],
            'backend' => [Role::Backend],
            'frontend' => [Role::Frontend],
            'pm' => [Role::Pm],
            'qa' => [Role::Qa],
            'designer' => [Role::Designer],
        ];
    }

    /**
     * Every role except the owner, who may change any tool and see the user list.
     *
     * @return array<string, array{Role}>
     */
    public static function nonOwnerRoles(): array
    {
        return array_diff_key(self::allRoles(), ['owner' => true]);
    }
}
