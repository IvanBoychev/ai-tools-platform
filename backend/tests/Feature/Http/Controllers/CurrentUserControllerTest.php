<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CurrentUserControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{Role, string, string}>
     */
    public static function roles(): array
    {
        return [
            'owner' => [Role::Owner, 'owner', 'Owner'],
            'backend' => [Role::Backend, 'backend', 'Backend'],
            'frontend' => [Role::Frontend, 'frontend', 'Frontend'],
            'pm' => [Role::Pm, 'pm', 'PM'],
            'qa' => [Role::Qa, 'qa', 'QA'],
            'designer' => [Role::Designer, 'designer', 'Designer'],
        ];
    }

    public function test_guest_request_returns_401(): void
    {
        $response = $this->getJson('/api/user');

        $response->assertUnauthorized();
    }

    #[DataProvider('roles')]
    public function test_returns_the_logged_in_user_as_flat_json_with_role_value_and_label(Role $role, string $value, string $label): void
    {
        $user = User::factory()->withRole($role)->create();

        $response = $this->actingAs($user)->getJson('/api/user');

        $response->assertOk();
        $response->assertExactJson([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => ['value' => $value, 'label' => $label],
        ]);
    }

    public function test_does_not_expose_password_or_two_factor_fields(): void
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => 'plain-two-factor-secret',
            'two_factor_recovery_codes' => '["plain-recovery-code"]',
            'two_factor_confirmed_at' => now(),
        ])->save();

        $response = $this->actingAs($user)->getJson('/api/user');

        $response->assertOk();
        foreach (['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'] as $field) {
            $response->assertJsonMissingPath($field);
        }
        $response->assertDontSee('plain-two-factor-secret');
        $response->assertDontSee('plain-recovery-code');
    }
}
