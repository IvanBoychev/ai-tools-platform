<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class RoleControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_returns_every_role_as_value_and_label_in_enum_order(): void
    {
        $response = $this->actingAs(User::factory()->create())->getJson('/api/roles');

        $response->assertOk();
        $response->assertExactJson([
            ['value' => 'owner', 'label' => 'Owner'],
            ['value' => 'backend', 'label' => 'Backend'],
            ['value' => 'frontend', 'label' => 'Frontend'],
            ['value' => 'pm', 'label' => 'PM'],
            ['value' => 'qa', 'label' => 'QA'],
            ['value' => 'designer', 'label' => 'Designer'],
        ]);
    }

    public function test_the_list_always_matches_the_enum(): void
    {
        $response = $this->actingAs(User::factory()->create())->getJson('/api/roles');

        $this->assertSame(
            array_map(fn (Role $role) => $role->value, Role::cases()),
            $response->json('*.value'),
        );
    }
}
