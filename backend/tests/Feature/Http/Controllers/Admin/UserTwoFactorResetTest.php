<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\TwoFactorPolicy;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * `POST /api/admin/users/{user}/two-factor/reset`: the owner clears another user's 2FA (Day 4, D3).
 */
class UserTwoFactorResetTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    private function reset(User $owner, User|int $target): TestResponse
    {
        $id = $target instanceof User ? $target->id : $target;

        return $this->asSpa()->withConfirmedPassword()->actingAs($owner)->postJson("/api/admin/users/{$id}/two-factor/reset");
    }

    public function test_the_owner_clears_secret_codes_and_confirmation_of_another_user(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();

        $this->reset($owner, $qa)
            ->assertOk()
            ->assertJsonPath('id', $qa->id)
            ->assertJsonPath('two_factor_enabled', false);

        $qa->refresh();
        $this->assertNull($qa->two_factor_secret);
        $this->assertNull($qa->two_factor_recovery_codes);
        $this->assertNull($qa->two_factor_confirmed_at);
    }

    public function test_it_can_reset_another_owner_and_an_unconfirmed_setup(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $otherOwner = User::factory()->withRole(Role::Owner)->create();
        $halfway = User::factory()->withRole(Role::Pm)->withUnconfirmedTwoFactor()->create();

        $this->reset($owner, $otherOwner)->assertOk();
        $this->reset($owner, $halfway)->assertOk();

        $this->assertFalse($otherOwner->fresh()->hasAnyTwoFactorData());
        $this->assertFalse($halfway->fresh()->hasAnyTwoFactorData());
    }

    public function test_it_is_audited_with_the_actor_and_the_subject_and_no_secret(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $secret = $this->twoFactorSecretOf($qa);
        $codes = $this->recoveryCodesOf($qa);

        $this->reset($owner, $qa)->assertOk();

        $log = AuditLog::query()->where('action', 'admin.two_factor_reset')->sole();
        $this->assertSame($owner->id, $log->user_id);
        $this->assertSame($qa->id, $log->subject_id);
        $this->assertSame($qa->name, $log->subject_label);
        $this->assertSame(['via' => 'api'], $log->metadata);
        $dump = json_encode($log->getAttributes());
        $this->assertStringNotContainsString($secret, $dump);
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $dump);
        }
    }

    public function test_the_owner_cannot_reset_their_own_2fa(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $before = $this->twoFactorStateOf($owner);

        $this->reset($owner, $owner)
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'Не можете да нулирате собствената си двуфакторна защита.']);

        $this->assertSame($before, $this->twoFactorStateOf($owner));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_a_self_reset_is_403_even_without_a_password_confirmation(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();

        // The policy answers before the confirmation, so a self-reset is never a "confirm and retry".
        $this->asSpa()->actingAs($owner)->postJson("/api/admin/users/{$owner->id}/two-factor/reset")->assertForbidden();
    }

    public function test_it_needs_a_recent_password_confirmation(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();

        $this->asSpa()->actingAs($owner)->postJson("/api/admin/users/{$qa->id}/two-factor/reset")->assertStatus(423);

        $this->assertTrue($qa->fresh()->hasEnabledTwoFactorAuthentication());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_a_user_without_any_2fa_is_422_and_nothing_is_logged(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $qa = User::factory()->withRole(Role::Qa)->create();

        $this->reset($owner, $qa)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user' => 'Потребителят няма включена двуфакторна защита.']);

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_an_unknown_user_is_404(): void
    {
        $this->reset(User::factory()->withRole(Role::Owner)->create(), 999999)->assertNotFound();
    }

    public function test_a_user_who_must_have_2fa_is_locked_out_after_the_reset_until_they_set_it_up_again(): void
    {
        $this->setTwoFactorPolicy(TwoFactorPolicy::All);
        $owner = User::factory()->withRole(Role::Owner)->create();
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $this->actingAs($qa)->getJson('/api/tools')->assertOk();

        $this->reset($owner, $qa)->assertOk();

        // `fresh()`: the in-memory model of the test still has the old 2FA columns; a real request
        // loads the user again.
        $this->actingAs($qa->fresh())->getJson('/api/tools')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
        $this->getJson('/api/user')->assertOk()->assertJsonFragment(['two_factor_enabled' => false]);
    }

    public function test_the_reset_ends_the_sessions_of_that_user_only_and_rotates_the_remember_token(): void
    {
        config(['session.driver' => 'database']);
        $owner = User::factory()->withRole(Role::Owner)->create();
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $bystander = User::factory()->withRole(Role::Pm)->create();
        $this->insertSession('qa-phone', $qa);
        $this->insertSession('qa-laptop', $qa);
        $this->insertSession('pm-laptop', $bystander);
        $tokenBefore = $qa->remember_token;

        $this->reset($owner, $qa)->assertOk();

        $this->assertDatabaseMissing('sessions', ['user_id' => $qa->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'pm-laptop']);
        $this->assertNotSame($tokenBefore, $qa->fresh()->remember_token);
    }

    public function test_a_failed_reset_leaves_the_sessions_alone(): void
    {
        config(['session.driver' => 'database']);
        $owner = User::factory()->withRole(Role::Owner)->create();
        $qa = User::factory()->withRole(Role::Qa)->create(); // nothing to reset
        $this->insertSession('qa-phone', $qa);

        $this->reset($owner, $qa)->assertUnprocessable();

        $this->assertDatabaseHas('sessions', ['id' => 'qa-phone']);
    }

    private function insertSession(string $id, User $user): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->unix()]);
    }

    public function test_the_reset_user_can_log_in_with_the_password_alone_until_they_enable_2fa_again(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $qa = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $this->reset($owner, $qa)->assertOk();
        $this->forgetLogin();

        $this->postJson('/login', ['email' => $qa->email, 'password' => 'password'])
            ->assertOk()->assertJsonMissing(['two_factor' => true]);
        $this->assertAuthenticatedAs($qa);
    }
}
