<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvidesRoles;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use LazilyRefreshDatabase;
    use ProvidesRoles;

    public function test_guest_request_returns_401(): void
    {
        $this->getJson('/api/users')->assertUnauthorized();
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_every_other_role_gets_403(Role $role): void
    {
        $user = User::factory()->withRole($role)->create();
        User::factory()->create();

        $this->actingAs($user)->getJson('/api/users')->assertForbidden();
    }

    public function test_the_owner_gets_every_user_as_a_flat_list_ordered_by_name(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create(['name' => 'Ива']);
        $boris = User::factory()->withRole(Role::Qa)->create(['name' => 'Борис']);
        $ana = User::factory()->withRole(Role::Pm)->create(['name' => 'Ана']);

        $response = $this->actingAs($owner)->getJson('/api/users');

        $response->assertOk();
        $response->assertExactJson([
            ['id' => $ana->id, 'name' => 'Ана', 'email' => $ana->email, 'role' => ['value' => 'pm', 'label' => 'PM'], 'two_factor_enabled' => false, 'two_factor_required' => false],
            ['id' => $boris->id, 'name' => 'Борис', 'email' => $boris->email, 'role' => ['value' => 'qa', 'label' => 'QA'], 'two_factor_enabled' => false, 'two_factor_required' => false],
            ['id' => $owner->id, 'name' => 'Ива', 'email' => $owner->email, 'role' => ['value' => 'owner', 'label' => 'Owner'], 'two_factor_enabled' => true, 'two_factor_required' => true],
        ]);
    }

    public function test_each_row_says_whether_the_user_has_2fa_without_exposing_it(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $with = User::factory()->withTwoFactor()->create(['name' => 'Aaa']);
        $unconfirmed = User::factory()->withUnconfirmedTwoFactor()->create(['name' => 'Bbb']);
        $without = User::factory()->create(['name' => 'Ccc']);

        $rows = collect($this->actingAs($owner)->getJson('/api/users')->assertOk()->json())->keyBy('id');

        $this->assertTrue($rows[$with->id]['two_factor_enabled']);
        $this->assertFalse($rows[$unconfirmed->id]['two_factor_enabled']);
        $this->assertFalse($rows[$without->id]['two_factor_enabled']);
    }

    #[DataProvider('secretFields')]
    public function test_does_not_expose_the_secret_field(string $field): void
    {
        $owner = $this->ownerAndUserWithTwoFactorSecrets();

        $response = $this->actingAs($owner)->getJson('/api/users');

        $response->assertOk();
        foreach ($response->json() as $index => $row) {
            $this->assertArrayNotHasKey($field, $row, "Row {$index} leaks {$field}.");
        }
    }

    public function test_response_body_does_not_contain_the_secret_values(): void
    {
        $owner = $this->ownerAndUserWithTwoFactorSecrets();

        $response = $this->actingAs($owner)->getJson('/api/users');

        $response->assertOk();
        $response->assertDontSee('plain-two-factor-secret');
        $response->assertDontSee('plain-recovery-code');
        $response->assertDontSee($owner->password, false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function secretFields(): array
    {
        return [
            'password' => ['password'],
            'remember_token' => ['remember_token'],
            'two_factor_secret' => ['two_factor_secret'],
            'two_factor_recovery_codes' => ['two_factor_recovery_codes'],
            'two_factor_confirmed_at' => ['two_factor_confirmed_at'],
            'email_verified_at' => ['email_verified_at'],
            'created_at' => ['created_at'],
            'updated_at' => ['updated_at'],
        ];
    }

    /**
     * The owner (who makes the request) plus a second user whose two-factor columns are
     * populated, so a leak of any column would show up in the list.
     */
    private function ownerAndUserWithTwoFactorSecrets(): User
    {
        $owner = User::factory()->withRole(Role::Owner)->create();

        $member = User::factory()->create();
        $member->forceFill([
            'two_factor_secret' => 'plain-two-factor-secret',
            'two_factor_recovery_codes' => '["plain-recovery-code"]',
            'two_factor_confirmed_at' => now(),
            'remember_token' => 'plain-remember-token',
        ])->save();

        return $owner;
    }
}
