<?php

namespace Tests\Feature\Models;

use App\Enums\Role;
use App\Models\Tool;
use App\Models\ToolRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ToolRoleTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{Role, string}>
     */
    public static function roles(): array
    {
        return [
            'owner' => [Role::Owner, 'owner'],
            'backend' => [Role::Backend, 'backend'],
            'frontend' => [Role::Frontend, 'frontend'],
            'pm' => [Role::Pm, 'pm'],
            'qa' => [Role::Qa, 'qa'],
            'designer' => [Role::Designer, 'designer'],
        ];
    }

    #[DataProvider('roles')]
    public function test_role_is_stored_as_its_value_and_cast_back_to_the_enum(Role $role, string $value): void
    {
        $tool = Tool::factory()->create();

        $tool->roles()->create(['role' => $role]);

        $this->assertDatabaseHas('tool_roles', ['tool_id' => $tool->id, 'role' => $value]);
        $this->assertSame($role, ToolRole::where('tool_id', $tool->id)->firstOrFail()->role);
    }

    public function test_a_tool_cannot_have_the_same_role_twice(): void
    {
        $tool = Tool::factory()->withRoles(Role::Qa)->create();

        $this->assertThrows(
            fn () => $tool->roles()->create(['role' => Role::Qa]),
            UniqueConstraintViolationException::class,
        );
    }

    public function test_the_same_role_can_be_used_by_different_tools(): void
    {
        Tool::factory()->count(2)->withRoles(Role::Qa)->create();

        $this->assertDatabaseCount('tool_roles', 2);
    }

    public function test_tool_relation_returns_the_tool(): void
    {
        $tool = Tool::factory()->withRoles(Role::Pm)->create();

        $this->assertTrue($tool->roles->firstOrFail()->tool->is($tool));
    }

    public function test_deleting_a_single_instance_fails_instead_of_deleting_the_wrong_rows(): void
    {
        $tool = Tool::factory()->withRoles(Role::Pm, Role::Qa)->create();

        $this->assertThrows(
            fn () => $tool->roles->firstOrFail()->delete(),
            LogicException::class,
            'No primary key defined on model.',
        );
        $this->assertDatabaseCount('tool_roles', 2);
    }

    public function test_roles_can_be_replaced_with_query_level_calls(): void
    {
        $tool = Tool::factory()->withRoles(Role::Pm, Role::Qa)->create();

        $tool->roles()->delete();
        $tool->roles()->create(['role' => Role::Designer]);

        $this->assertSame([Role::Designer], $tool->roles()->get()->pluck('role')->all());
    }
}
