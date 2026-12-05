<?php

namespace Tests\Feature\Console;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * `php artisan user:reset-two-factor {email}`: the break-glass for a lost owner 2FA.
 */
class ResetUserTwoFactorTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    private function question(User $user): string
    {
        return "Clear the two-factor authentication of {$user->name} <{$user->email}>?";
    }

    public function test_it_clears_the_2fa_after_a_confirmation_and_audits_it_without_an_actor(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $secret = $this->twoFactorSecretOf($owner);

        $this->artisan('user:reset-two-factor', ['email' => $owner->email])
            ->expectsConfirmation($this->question($owner), 'yes')
            ->assertSuccessful();

        $this->assertFalse($owner->fresh()->hasAnyTwoFactorData());
        $log = AuditLog::query()->where('action', 'admin.two_factor_reset')->sole();
        $this->assertNull($log->user_id);
        $this->assertSame($owner->id, $log->subject_id);
        $this->assertSame(['via' => 'console'], $log->metadata);
        $this->assertStringNotContainsString($secret, json_encode($log->getAttributes()));
    }

    public function test_it_also_ends_the_sessions_of_that_user(): void
    {
        config(['session.driver' => 'database']);
        $owner = User::factory()->withRole(Role::Owner)->create();
        DB::table('sessions')->insert(['id' => 'owner-phone', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => now()->unix()]);

        $this->artisan('user:reset-two-factor', ['email' => $owner->email])
            ->expectsConfirmation($this->question($owner), 'yes')
            ->assertSuccessful();

        $this->assertDatabaseMissing('sessions', ['id' => 'owner-phone']);
    }

    public function test_declining_the_confirmation_changes_nothing(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();

        $this->artisan('user:reset-two-factor', ['email' => $owner->email])
            ->expectsConfirmation($this->question($owner), 'no')
            ->assertFailed();

        $this->assertTrue($owner->fresh()->hasEnabledTwoFactorAuthentication());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_the_email_is_matched_case_insensitively(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create(['email' => 'boss@example.test']);

        $this->artisan('user:reset-two-factor', ['email' => 'Boss@Example.TEST'])
            ->expectsConfirmation($this->question($owner), 'yes')
            ->assertSuccessful();

        $this->assertFalse($owner->fresh()->hasAnyTwoFactorData());
    }

    public function test_an_unknown_email_fails_without_asking(): void
    {
        $this->artisan('user:reset-two-factor', ['email' => 'nobody@example.test'])->assertFailed();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_a_user_without_2fa_is_a_no_op_that_does_not_ask(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();

        $this->artisan('user:reset-two-factor', ['email' => $qa->email])->assertSuccessful();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_after_the_reset_the_owner_logs_in_with_the_password_and_must_set_2fa_up_again(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $this->artisan('user:reset-two-factor', ['email' => $owner->email])
            ->expectsConfirmation($this->question($owner), 'yes')
            ->assertSuccessful();

        $this->postJson('/login', ['email' => $owner->email, 'password' => 'password'])->assertOk()->assertJsonMissing(['two_factor' => true]);

        $this->getJson('/api/tools')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    }
}
