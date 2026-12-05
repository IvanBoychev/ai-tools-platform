<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Enums\TwoFactorPolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * A user who must have 2FA can neither drop it (disable) nor silently swap it (`force` enable).
 * Fortify 1.44 allows both: `DELETE /user/two-factor-authentication` clears everything, and
 * `POST /user/two-factor-authentication` with `force=true` replaces the secret and recovery codes
 * while `two_factor_confirmed_at` stays set.
 */
class TwoFactorDisableGuardTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    private const REQUIRED = 'Двуфакторната защита е задължителна за вашия профил и не може да бъде изключена.';

    /**
     * @return array<string, mixed>
     */
    private function twoFactorState(User $user): array
    {
        return $this->twoFactorStateOf($user);
    }

    public function test_the_owner_cannot_disable_their_2fa(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $before = $this->twoFactorState($owner);

        $this->actingAs($owner)->withConfirmedPassword()->deleteJson('/user/two-factor-authentication')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['two_factor' => self::REQUIRED]);

        $this->assertSame($before, $this->twoFactorState($owner));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_everyone_must_keep_2fa_when_the_policy_is_all(): void
    {
        $this->setTwoFactorPolicy(TwoFactorPolicy::All);
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $before = $this->twoFactorState($qa);

        $this->actingAs($qa)->withConfirmedPassword()->deleteJson('/user/two-factor-authentication')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['two_factor' => self::REQUIRED]);

        $this->assertSame($before, $this->twoFactorState($qa));
    }

    public function test_a_user_who_does_not_have_to_can_disable_it_and_it_is_audited(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();

        $this->actingAs($qa)->withConfirmedPassword()->deleteJson('/user/two-factor-authentication')->assertSuccessful();

        $this->assertFalse($qa->fresh()->hasAnyTwoFactorData());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.two_factor_disabled', 'user_id' => $qa->id]);
    }

    public function test_disabling_still_needs_the_password_confirmation(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();

        $this->actingAs($qa)->deleteJson('/user/two-factor-authentication')->assertStatus(423);

        $this->assertTrue($qa->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_force_enable_cannot_replace_the_owners_confirmed_2fa(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $before = $this->twoFactorState($owner);

        $this->actingAs($owner)->withConfirmedPassword()
            ->postJson('/user/two-factor-authentication', ['force' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['two_factor' => self::REQUIRED]);

        // Nothing moved: not the secret, not the recovery codes, not the confirmation.
        $this->assertSame($before, $this->twoFactorState($owner));
    }

    public function test_force_enable_cannot_replace_a_confirmed_2fa_of_a_user_who_does_not_have_to_have_one(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $before = $this->twoFactorState($qa);

        $this->actingAs($qa)->withConfirmedPassword()
            ->postJson('/user/two-factor-authentication', ['force' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['two_factor' => 'Двуфакторната защита вече е включена. За да я смените, първо я изключете.']);

        $this->assertSame($before, $this->twoFactorState($qa));
    }

    public function test_force_enable_cannot_replace_the_confirmed_2fa_under_the_all_policy(): void
    {
        $this->setTwoFactorPolicy(TwoFactorPolicy::All);
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $before = $this->twoFactorState($qa);

        $this->actingAs($qa)->withConfirmedPassword()
            ->postJson('/user/two-factor-authentication', ['force' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['two_factor' => self::REQUIRED]);

        $this->assertSame($before, $this->twoFactorState($qa));
    }

    public function test_enable_without_force_leaves_a_confirmed_2fa_alone(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $before = $this->twoFactorState($owner);

        $this->actingAs($owner)->withConfirmedPassword()->postJson('/user/two-factor-authentication')->assertOk();

        $this->assertSame($before, $this->twoFactorState($owner));
    }

    public function test_force_may_restart_a_setup_that_was_never_confirmed(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->withUnconfirmedTwoFactor()->create();
        $oldSecret = $this->twoFactorSecretOf($owner);

        $this->actingAs($owner)->withConfirmedPassword()
            ->postJson('/user/two-factor-authentication', ['force' => true])
            ->assertOk();

        $this->assertNotSame($oldSecret, $this->twoFactorSecretOf($owner));
        $this->assertNull($owner->fresh()->two_factor_confirmed_at); // still not enabled until confirmed
    }

    public function test_force_works_for_a_user_without_any_2fa(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();

        $this->actingAs($qa)->withConfirmedPassword()
            ->postJson('/user/two-factor-authentication', ['force' => true])
            ->assertOk();

        $this->assertNotNull($qa->fresh()->two_factor_secret);
    }

    public function test_the_policy_change_makes_disabling_impossible_at_once(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $this->actingAs($qa)->withConfirmedPassword();
        $this->setTwoFactorPolicy(TwoFactorPolicy::All);

        $this->deleteJson('/user/two-factor-authentication')->assertUnprocessable();
        $this->assertTrue($qa->fresh()->hasEnabledTwoFactorAuthentication());
    }
}
