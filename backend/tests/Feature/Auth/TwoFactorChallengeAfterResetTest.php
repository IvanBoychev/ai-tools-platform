<?php

namespace Tests\Feature\Auth;

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Models\User;
use App\Services\TwoFactorResetter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * The 2FA challenge after the owner reset that user's 2FA (Day 5, Stage 2, item 2).
 *
 * The password step stores `login.id` in a *guest* session. A reset deletes the user's sessions by
 * `user_id`, which never matches that one, so the challenge went on with a user who has no secret:
 * Fortify decrypted `null` for a TOTP code (a 500) and answered a recovery code with a misleading
 * 422 and an `auth.two_factor_challenge_failed` row. Now the challenge ends with a 409 and a
 * `two_factor_reset` code; the frontend goes back to the login form.
 */
class TwoFactorChallengeAfterResetTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    private const RESET_ANSWER = [
        'message' => 'Двуфакторната защита е нулирана. Влез отново.',
        'code' => 'two_factor_reset',
    ];

    /** A user at the challenge step: right password, nobody logged in yet. */
    private function userAtTheChallenge(): User
    {
        $user = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();

        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertExactJson(['two_factor' => true]);
        $this->assertSame($user->id, session('login.id'));

        return $user;
    }

    private function ownerResets(User $user): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();

        $this->assertTrue(app(TwoFactorResetter::class)->reset($user, actor: $owner));
    }

    private function assertChallengeEnded(User $user): void
    {
        $this->assertGuest();
        $this->assertNull(session('login.id'));
        $this->assertNull(session('login.remember'));

        // Not a wrong code and not a login: the reset is the only row about this user's 2FA.
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::AuthTwoFactorChallengeFailed->value]);
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::AuthRecoveryCodeUsed->value]);
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::AuthLogin->value]);

        // The challenge is over: another try has no password step behind it (the existing 422).
        $this->postJson('/two-factor-challenge', ['code' => $this->totp()])->assertUnprocessable();

        // And the user can log in again, with the password alone.
        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertExactJson(['two_factor' => false]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_totp_code_after_a_reset_ends_the_challenge(): void
    {
        $user = $this->userAtTheChallenge();
        $this->ownerResets($user);

        $this->postJson('/two-factor-challenge', ['code' => $this->totp()])
            ->assertStatus(409)
            ->assertExactJson(self::RESET_ANSWER);

        $this->assertChallengeEnded($user);
    }

    public function test_a_recovery_code_after_a_reset_ends_the_challenge(): void
    {
        $user = $this->userAtTheChallenge();
        $recoveryCode = $this->recoveryCodesOf($user)[0];
        $this->ownerResets($user);

        $this->postJson('/two-factor-challenge', ['recovery_code' => $recoveryCode])
            ->assertStatus(409)
            ->assertExactJson(self::RESET_ANSWER);

        $this->assertChallengeEnded($user);
    }

    public function test_a_new_unconfirmed_setup_after_a_reset_does_not_let_the_old_challenge_through(): void
    {
        $user = $this->userAtTheChallenge();
        $this->ownerResets($user);

        // The user (or someone with their session elsewhere) starts a new setup: a secret, not confirmed.
        // A valid code for that secret must not finish the old challenge.
        $user->forceFill(User::factory()->withUnconfirmedTwoFactor()->make()->only([
            'two_factor_secret',
            'two_factor_recovery_codes',
        ]))->save();
        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());

        $this->postJson('/two-factor-challenge', ['code' => $this->totp()])
            ->assertStatus(409)
            ->assertExactJson(self::RESET_ANSWER);

        $this->assertGuest();
        $this->assertNull(session('login.id'));
    }

    public function test_the_answer_is_json_without_the_accept_header(): void
    {
        $user = $this->userAtTheChallenge();
        $this->ownerResets($user);

        $this->call('POST', '/two-factor-challenge', ['code' => $this->totp()])
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(self::RESET_ANSWER);
    }

    public function test_the_challenge_of_a_user_who_still_has_a_2fa_is_untouched(): void
    {
        $user = $this->userAtTheChallenge();

        $this->postJson('/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        $this->assertSame($user->id, session('login.id'));

        $this->postJson('/two-factor-challenge', ['code' => $this->totp()])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }
}
