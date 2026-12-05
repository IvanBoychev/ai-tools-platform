<?php

namespace Tests\Feature\Listeners;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * The authentication events in the audit log (Day 4, D7), and that none of them leaks a secret.
 */
class AuthAuditTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    /**
     * @return list<string>
     */
    private function actions(): array
    {
        return AuditLog::query()->orderBy('id')->get()->map(fn (AuditLog $log): string => $log->action->value)->all();
    }

    private function logFor(string $action): AuditLog
    {
        return AuditLog::query()->where('action', $action)->sole();
    }

    public function test_a_login_without_2fa_writes_auth_login(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();

        $this->postJson('/login', ['email' => $qa->email, 'password' => 'password', 'remember' => true])->assertOk();

        $this->assertSame(['auth.login'], $this->actions());
        $log = $this->logFor('auth.login');
        $this->assertSame($qa->id, $log->user_id);
        $this->assertSame($qa->id, $log->subject_id);
        $this->assertSame(['remember' => true], $log->metadata);
        $this->assertNotNull($log->ip);
    }

    public function test_a_login_with_2fa_is_logged_only_when_the_challenge_succeeds(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();

        $this->postJson('/login', ['email' => $qa->email, 'password' => 'password'])->assertExactJson(['two_factor' => true]);
        $this->assertSame([], $this->actions()); // the password alone is not a login

        $this->postJson('/two-factor-challenge', ['code' => $this->totp()])->assertNoContent();

        $this->assertSame(['auth.login'], $this->actions());
        $this->assertSame($qa->id, $this->logFor('auth.login')->user_id);
    }

    public function test_an_unknown_email_writes_auth_login_failed_with_the_lowercased_email_and_no_user(): void
    {
        $this->postJson('/login', ['email' => 'Nobody@Example.TEST', 'password' => 'wrong-password-xyz'])->assertUnprocessable();

        $log = $this->logFor('auth.login_failed');
        $this->assertNull($log->user_id);
        $this->assertNull($log->subject_type);
        $this->assertSame(['email' => 'nobody@example.test'], $log->metadata);
    }

    /**
     * Security review of the whole PR, L2: a password typed into the email field was stored as `email`.
     */
    public function test_a_value_that_is_not_an_email_address_is_never_stored_in_the_failed_login_row(): void
    {
        $typedPassword = 'Hunter2-secret-passphrase';

        $this->postJson('/login', ['email' => $typedPassword, 'password' => 'wrong-password-xyz'])->assertUnprocessable();

        $log = $this->logFor('auth.login_failed');
        // assertEquals: MySQL's JSON column reorders object keys.
        $this->assertEquals(['email' => null, 'email_invalid' => true], $log->metadata);
        $this->assertStringNotContainsString($typedPassword, json_encode($log->toArray()));
        $this->assertStringNotContainsStringIgnoringCase($typedPassword, (string) $this->actingAs(User::factory()->withRole(Role::Owner)->create())
            ->getJson('/api/admin/audit-logs')->getContent());
    }

    public function test_a_wrong_password_writes_auth_login_failed(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();

        $this->postJson('/login', ['email' => $qa->email, 'password' => 'wrong-password-xyz'])->assertUnprocessable();

        $this->assertSame(['auth.login_failed'], $this->actions());
        $this->assertSame(['email' => $qa->email], $this->logFor('auth.login_failed')->metadata);
        $this->assertNull($this->logFor('auth.login_failed')->user_id); // the account was not proven
    }

    public function test_a_wrong_password_for_a_user_with_2fa_writes_exactly_one_login_failed_and_no_challenge_rows(): void
    {
        // This goes through Fortify's `RedirectIfTwoFactorAuthenticatable`, not the normal attempt.
        $owner = User::factory()->withRole(Role::Owner)->create();

        $this->postJson('/login', ['email' => $owner->email, 'password' => 'wrong-password-xyz'])
            ->assertUnprocessable()
            ->assertJsonMissing(['two_factor' => true]);

        $this->assertSame(['auth.login_failed'], $this->actions());
        $this->assertSame(['email' => $owner->email], $this->logFor('auth.login_failed')->metadata);
    }

    public function test_a_wrong_challenge_code_writes_a_failure_with_the_method_but_not_the_code(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $this->postJson('/login', ['email' => $qa->email, 'password' => 'password']);

        $this->postJson('/two-factor-challenge', ['code' => '987654'])->assertUnprocessable();
        $this->postJson('/two-factor-challenge', ['recovery_code' => 'wrong-recovery-code'])->assertUnprocessable();

        $logs = AuditLog::query()->where('action', 'auth.two_factor_challenge_failed')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(['method' => 'totp'], $logs[0]->metadata);
        $this->assertSame(['method' => 'recovery_code'], $logs[1]->metadata);
        $this->assertSame($qa->id, $logs[0]->user_id);
        $dump = json_encode(AuditLog::all()->map->getAttributes());
        $this->assertStringNotContainsString('987654', $dump);
        $this->assertStringNotContainsString('wrong-recovery-code', $dump);
    }

    public function test_a_recovery_code_login_writes_recovery_code_used_then_login(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $code = $this->recoveryCodesOf($qa)[0];
        $this->postJson('/login', ['email' => $qa->email, 'password' => 'password']);

        $this->postJson('/two-factor-challenge', ['recovery_code' => $code])->assertNoContent();

        $this->assertSame(['auth.recovery_code_used', 'auth.login'], $this->actions());
        $this->assertNull($this->logFor('auth.recovery_code_used')->metadata);
        $this->assertStringNotContainsString($code, json_encode(AuditLog::all()->map->getAttributes()));
    }

    public function test_logout_writes_auth_logout(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();

        $this->actingAs($qa)->postJson('/logout')->assertNoContent();

        $this->assertSame(['auth.logout'], $this->actions());
        $this->assertSame($qa->id, $this->logFor('auth.logout')->user_id);
    }

    public function test_the_2fa_lifecycle_is_logged_when_it_takes_effect_not_when_the_secret_is_generated(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();
        $this->actingAs($qa)->withConfirmedPassword();

        $this->postJson('/user/two-factor-authentication')->assertOk();
        $this->assertSame([], $this->actions()); // a generated secret is not a 2FA yet

        $this->postJson('/user/confirmed-two-factor-authentication', ['code' => $this->totp(0, $this->twoFactorSecretOf($qa))])->assertOk();
        $this->postJson('/user/two-factor-recovery-codes')->assertOk();
        $this->deleteJson('/user/two-factor-authentication')->assertSuccessful();

        $this->assertSame([
            'auth.two_factor_enabled',
            'auth.recovery_codes_regenerated',
            'auth.two_factor_disabled',
        ], $this->actions());
        foreach (AuditLog::all() as $log) {
            $this->assertSame($qa->id, $log->user_id);
            $this->assertNull($log->metadata);
        }
    }

    public function test_a_wrong_password_confirmation_is_not_a_failed_login(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();

        $this->actingAs($qa)->postJson('/user/confirm-password', ['password' => 'wrong-password-xyz'])->assertUnprocessable();

        $this->assertSame([], $this->actions());
    }

    public function test_no_audit_row_contains_a_password_a_code_a_secret_or_a_session_id(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create(['email' => 'secretless@example.test']);
        $secret = $this->twoFactorSecretOf($qa);
        $recovery = $this->recoveryCodesOf($qa)[0];
        $goodCode = $this->totp();
        $badCode = '135790';
        $badPassword = 'wrong-password-xyz';

        $this->postJson('/login', ['email' => 'secretless@example.test', 'password' => $badPassword]);
        $this->postJson('/login', ['email' => 'secretless@example.test', 'password' => 'password']);
        $this->postJson('/two-factor-challenge', ['code' => $badCode]);
        $this->postJson('/two-factor-challenge', ['code' => $goodCode])->assertNoContent();
        $this->postJson('/logout');
        $this->postJson('/login', ['email' => 'secretless@example.test', 'password' => 'password']);
        $this->postJson('/two-factor-challenge', ['recovery_code' => $recovery])->assertNoContent();
        $sessionId = session()->getId();

        // failed login, failed challenge, login, logout, recovery code used, login
        $this->assertSame(['auth.login_failed', 'auth.two_factor_challenge_failed', 'auth.login', 'auth.logout', 'auth.recovery_code_used', 'auth.login'], $this->actions());
        $dump = json_encode(AuditLog::all()->map->getAttributes());
        foreach ([$badPassword, 'password"', $secret, $recovery, $goodCode, $badCode, $sessionId, $qa->password, $qa->two_factor_secret] as $forbidden) {
            $this->assertStringNotContainsString((string) $forbidden, $dump);
        }
        // Metadata keys are a short whitelist.
        foreach (AuditLog::all() as $log) {
            $this->assertEmpty(array_diff(array_keys($log->metadata ?? []), ['remember', 'email', 'method']));
        }
    }
}
