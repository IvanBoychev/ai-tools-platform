<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * The Fortify TOTP flow end to end: setup, login challenge, replay, recovery codes, throttling.
 * Fortify decides the status codes (challenge answer 204, wrong code 422); these tests pin them
 * because the Stage 3b frontend depends on them.
 */
class TwoFactorFlowTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    private function login(User $user, string $password = 'password'): TestResponse
    {
        return $this->postJson('/login', ['email' => $user->email, 'password' => $password]);
    }

    private function userWithTwoFactor(Role $role = Role::Qa): User
    {
        return User::factory()->withRole($role)->withTwoFactor()->create();
    }

    public function test_the_full_setup_then_login_flow(): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();

        // 1. Enable: needs the password confirmation first, and only generates an unconfirmed secret.
        $this->actingAs($user)->postJson('/user/two-factor-authentication')->assertStatus(423);
        $this->withConfirmedPassword()->postJson('/user/two-factor-authentication')->assertOk();
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());

        // 2. The QR code and the key for manual entry.
        $secret = $this->twoFactorSecretOf($user);
        $this->getJson('/user/two-factor-secret-key')->assertOk()->assertExactJson(['secretKey' => $secret]);
        $this->getJson('/user/two-factor-qr-code')->assertOk()
            ->assertJsonStructure(['svg', 'url'])
            ->assertJsonFragment(['url' => $user->twoFactorQrCodeUrl()]);
        $this->assertCount(8, $this->getJson('/user/two-factor-recovery-codes')->assertOk()->json());

        // 3. Confirm with a code from the authenticator: only now does it count.
        $this->postJson('/user/confirmed-two-factor-authentication', ['code' => $this->totp(0, $secret)])->assertOk();
        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());

        // 4. A new login now stops at the challenge.
        $this->forgetLogin();
        $this->login($user)->assertOk()->assertExactJson(['two_factor' => true]);
        $this->assertGuest();

        // 5. The challenge logs in (next time step: the code used to confirm is already spent).
        $this->postJson('/two-factor-challenge', ['code' => $this->totp(1, $secret)])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_confirmation_code_does_not_enable_2fa(): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();
        $this->actingAs($user)->withConfirmedPassword()->postJson('/user/two-factor-authentication')->assertOk();

        $this->postJson('/user/confirmed-two-factor-authentication', ['code' => '000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => 'Невалиден код за двуфакторна защита.']);

        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());
        $this->forgetLogin();
        $this->login($user)->assertOk()->assertJsonMissing(['two_factor' => true]); // no challenge: not enabled
    }

    public function test_login_with_a_confirmed_2fa_asks_for_the_challenge_and_does_not_log_in(): void
    {
        $user = $this->userWithTwoFactor();

        $this->login($user)->assertOk()->assertExactJson(['two_factor' => true]);

        $this->assertGuest();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_the_owner_always_goes_through_the_challenge(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();

        $this->login($owner)->assertExactJson(['two_factor' => true]);
        $this->assertGuest();

        $this->postJson('/two-factor-challenge', ['code' => $this->totp()])->assertNoContent();
        $this->assertAuthenticatedAs($owner);
    }

    public function test_a_wrong_code_is_422_in_bulgarian_and_does_not_log_in(): void
    {
        $user = $this->userWithTwoFactor();
        $this->login($user);

        $this->postJson('/two-factor-challenge', ['code' => '123456'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => 'Невалиден код за двуфакторна защита.']);

        $this->assertGuest();
    }

    public function test_a_code_that_was_already_accepted_is_refused(): void
    {
        $user = $this->userWithTwoFactor();
        $this->login($user);
        $code = $this->totp();
        $this->postJson('/two-factor-challenge', ['code' => $code])->assertNoContent();

        // The same code, a second login: Fortify remembers accepted codes (replay protection).
        $this->forgetLogin();
        $this->login($user)->assertExactJson(['two_factor' => true]);
        $this->postJson('/two-factor-challenge', ['code' => $code])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_a_recovery_code_logs_in_once_and_is_replaced(): void
    {
        $user = $this->userWithTwoFactor();
        $codes = $this->recoveryCodesOf($user);
        $this->login($user);

        $this->postJson('/two-factor-challenge', ['recovery_code' => $codes[0]])->assertNoContent();
        $this->assertAuthenticatedAs($user);

        $after = $this->recoveryCodesOf($user);
        $this->assertCount(8, $after);
        $this->assertNotContains($codes[0], $after);
        $this->assertCount(7, array_intersect($after, $codes)); // the other seven are untouched

        // The spent code does not work again.
        $this->forgetLogin();
        $this->login($user);
        $this->postJson('/two-factor-challenge', ['recovery_code' => $codes[0]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['recovery_code' => 'Невалиден код за възстановяване.']);
        $this->assertGuest();

        // A different, unused one still does.
        $this->postJson('/two-factor-challenge', ['recovery_code' => $codes[1]])->assertNoContent();
    }

    public function test_the_challenge_without_the_password_step_is_refused(): void
    {
        $user = $this->userWithTwoFactor();

        // No `login.id` in the session: someone who never proved the password cannot try codes.
        $this->postJson('/two-factor-challenge', ['code' => $this->totp()])->assertUnprocessable();
        $this->postJson('/two-factor-challenge', ['recovery_code' => $this->recoveryCodesOf($user)[0]])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_a_wrong_password_never_reaches_the_challenge(): void
    {
        $user = $this->userWithTwoFactor();

        $this->login($user, 'wrong-password')->assertUnprocessable()->assertJsonMissing(['two_factor' => true]);

        $this->assertGuest();
        $this->postJson('/two-factor-challenge', ['code' => $this->totp()])->assertUnprocessable();
    }

    public function test_a_secret_that_was_never_confirmed_does_not_trigger_a_challenge(): void
    {
        $user = User::factory()->withRole(Role::Qa)->withUnconfirmedTwoFactor()->create();

        $this->login($user)->assertOk()->assertJsonMissing(['two_factor' => true]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_sixth_wrong_code_within_a_minute_is_429_even_for_a_correct_code(): void
    {
        $this->freezeTime();
        $user = $this->userWithTwoFactor();
        $this->login($user);

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        }

        $this->postJson('/two-factor-challenge', ['code' => '000000'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonFragment(['message' => 'Твърде много опити. Опитайте отново след 60 сек.']);
        // The lock holds for the right code too.
        $this->postJson('/two-factor-challenge', ['code' => $this->totp()])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_regenerating_recovery_codes_needs_the_password_and_replaces_all_eight(): void
    {
        $user = $this->userWithTwoFactor();
        $before = $this->recoveryCodesOf($user);

        $this->actingAs($user)->postJson('/user/two-factor-recovery-codes')->assertStatus(423);
        $this->assertSame($before, $this->recoveryCodesOf($user));

        $this->withConfirmedPassword()->postJson('/user/two-factor-recovery-codes')->assertOk();

        $after = $this->recoveryCodesOf($user);
        $this->assertCount(8, $after);
        $this->assertEmpty(array_intersect($before, $after));
    }
}
