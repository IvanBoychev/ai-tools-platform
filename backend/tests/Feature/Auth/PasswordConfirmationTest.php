<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * `password.confirm` (JSON answer 423) in front of the sensitive routes, and the limit on wrong
 * passwords Fortify itself does not have (Day 4, D9 and D10).
 */
class PasswordConfirmationTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function fortifyTwoFactorRoutes(): array
    {
        return [
            'enable' => ['POST', '/user/two-factor-authentication'],
            'disable' => ['DELETE', '/user/two-factor-authentication'],
            'confirm' => ['POST', '/user/confirmed-two-factor-authentication'],
            'qr code' => ['GET', '/user/two-factor-qr-code'],
            'secret key' => ['GET', '/user/two-factor-secret-key'],
            'recovery codes' => ['GET', '/user/two-factor-recovery-codes'],
            'regenerate recovery codes' => ['POST', '/user/two-factor-recovery-codes'],
        ];
    }

    #[DataProvider('fortifyTwoFactorRoutes')]
    public function test_every_2fa_route_answers_423_without_a_recent_password_confirmation(string $method, string $uri): void
    {
        $user = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();
        $before = $this->twoFactorStateOf($user);

        $this->actingAs($user)->json($method, $uri)
            ->assertStatus(423)
            ->assertExactJson(['message' => 'Потвърди паролата си, за да продължиш.']);

        $this->assertSame($before, $this->twoFactorStateOf($user));
    }

    public function test_the_admin_settings_update_and_the_2fa_reset_answer_423_without_confirmation(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $target = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();

        $this->asSpa()->actingAs($owner)
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])->assertStatus(423);
        $this->postJson("/api/admin/users/{$target->id}/two-factor/reset")->assertStatus(423);

        $this->assertDatabaseCount('settings', 0);
        $this->assertTrue($target->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_the_right_password_opens_the_gate(): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();

        $this->actingAs($user)->postJson('/user/confirm-password', ['password' => 'password'])->assertCreated();

        $this->assertNotNull(session('auth.password_confirmed_at'));
        $this->postJson('/user/two-factor-authentication')->assertOk();
    }

    public function test_a_wrong_password_is_422_in_bulgarian_and_confirms_nothing(): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();

        $this->actingAs($user)->postJson('/user/confirm-password', ['password' => 'nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'Паролата е грешна.']);

        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_the_confirmation_lasts_15_minutes(): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->subSeconds(899)->unix()])
            ->postJson('/user/two-factor-authentication')->assertOk();

        $this->withSession(['auth.password_confirmed_at' => now()->subSeconds(901)->unix()])
            ->deleteJson('/user/two-factor-authentication')->assertStatus(423);
    }

    public function test_the_sixth_wrong_password_in_a_minute_is_429_and_locks_the_right_one_too(): void
    {
        $this->freezeTime();
        $user = User::factory()->withRole(Role::Qa)->create();

        foreach (range(1, 5) as $attempt) {
            $this->actingAs($user)->postJson('/user/confirm-password', ['password' => 'nope'])->assertUnprocessable();
        }

        $this->postJson('/user/confirm-password', ['password' => 'nope'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonFragment(['message' => 'Твърде много опити. Опитайте отново след 60 сек.']);
        $this->postJson('/user/confirm-password', ['password' => 'password'])->assertTooManyRequests();
        $this->assertNull(session('auth.password_confirmed_at'));

        // A minute later the user may try again.
        $this->travel(61)->seconds();
        $this->postJson('/user/confirm-password', ['password' => 'password'])->assertCreated();
    }

    public function test_the_limit_is_per_user_and_a_right_password_resets_the_count(): void
    {
        $user = User::factory()->withRole(Role::Qa)->create();
        $other = User::factory()->withRole(Role::Pm)->create();

        foreach (range(1, 4) as $attempt) {
            $this->actingAs($user)->postJson('/user/confirm-password', ['password' => 'nope'])->assertUnprocessable();
        }
        $this->postJson('/user/confirm-password', ['password' => 'password'])->assertCreated(); // clears the count
        foreach (range(1, 4) as $attempt) {
            $this->postJson('/user/confirm-password', ['password' => 'nope'])->assertUnprocessable();
        }

        // Another user is not affected by the first one's failures.
        foreach (range(1, 5) as $attempt) {
            $this->actingAs($other)->postJson('/user/confirm-password', ['password' => 'nope'])->assertUnprocessable();
        }
        $this->actingAs($user)->postJson('/user/confirm-password', ['password' => 'nope'])->assertUnprocessable();
    }

    public function test_a_guest_cannot_confirm_a_password(): void
    {
        $this->postJson('/user/confirm-password', ['password' => 'password'])->assertUnauthorized();
    }
}
