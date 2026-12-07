<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Enums\TwoFactorPolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

class CurrentUserControllerTest extends TestCase
{
    use InteractsWithTwoFactor;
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

    public function test_guest_browser_request_to_api_returns_json_401_instead_of_a_redirect(): void
    {
        $response = $this->get('/api/tools/1', ['Accept' => 'text/html']);

        $response->assertUnauthorized();
        $response->assertJson(['message' => 'Не си влязъл в профила си.']);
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
            // An owner always has a confirmed 2FA in tests (factory) and must have one.
            'two_factor_enabled' => $role === Role::Owner,
            'two_factor_required' => $role === Role::Owner,
        ]);
    }

    public function test_reports_the_2fa_state_as_booleans(): void
    {
        $unconfirmed = User::factory()->withUnconfirmedTwoFactor()->create();
        $confirmed = User::factory()->withTwoFactor()->create();

        $this->actingAs($unconfirmed)->getJson('/api/user')->assertJsonFragment(['two_factor_enabled' => false]);
        $this->actingAs($confirmed)->getJson('/api/user')->assertJsonFragment(['two_factor_enabled' => true]);
    }

    public function test_the_2fa_required_flag_follows_the_policy(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();
        $this->actingAs($qa)->getJson('/api/user')->assertJsonFragment(['two_factor_required' => false]);

        $this->setTwoFactorPolicy(TwoFactorPolicy::All);

        // Locked out by the policy, but `GET /api/user` stays reachable to learn it.
        $this->actingAs($qa)->getJson('/api/user')->assertOk()->assertJsonFragment(['two_factor_required' => true]);
    }

    #[DataProvider('secretFields')]
    public function test_does_not_expose_the_secret_field(string $field): void
    {
        $user = $this->userWithTwoFactorSecrets();

        $response = $this->actingAs($user)->getJson('/api/user');

        $response->assertOk();
        $response->assertJsonMissingPath($field);
    }

    public function test_response_body_does_not_contain_the_two_factor_secret_values(): void
    {
        $user = $this->userWithTwoFactorSecrets();

        $response = $this->actingAs($user)->getJson('/api/user');

        $response->assertOk();
        $response->assertDontSee('plain-two-factor-secret');
        $response->assertDontSee('plain-recovery-code');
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
        ];
    }

    /**
     * A user whose two-factor columns are populated, so a leak would show up in the response.
     */
    private function userWithTwoFactorSecrets(): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => 'plain-two-factor-secret',
            'two_factor_recovery_codes' => '["plain-recovery-code"]',
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }
}
