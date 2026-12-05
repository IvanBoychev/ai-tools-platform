<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Base32 secret of every factory user with 2FA, so a test can compute a valid TOTP code.
     * Not a real secret: it exists only in test data.
     */
    public const TEST_TOTP_SECRET = 'FACTORYTESTSECR2';

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => Role::Frontend,
        ];
    }

    /**
     * Give the user a specific role.
     *
     * An owner always has a **confirmed 2FA** (like a real owner: the `two-factor.required`
     * middleware locks an owner without it out of every route), so the many tests that act as an
     * owner need no setup. A test about a missing 2FA calls `->withoutTwoFactor()` AFTER this.
     */
    public function withRole(Role $role): static
    {
        $state = $this->state(fn (array $attributes) => [
            'role' => $role,
        ]);

        return $role === Role::Owner ? $state->withTwoFactor() : $state;
    }

    /**
     * A confirmed 2FA: a secret (`TEST_TOTP_SECRET`), 8 recovery codes and `two_factor_confirmed_at`.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => $this->twoFactorColumns() + [
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * 2FA setup started but not confirmed with a code yet: a secret and recovery codes only.
     */
    public function withUnconfirmedTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => $this->twoFactorColumns() + [
            'two_factor_confirmed_at' => null,
        ]);
    }

    /**
     * No 2FA data at all.
     */
    public function withoutTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * @return array{two_factor_secret: string, two_factor_recovery_codes: string}
     */
    private function twoFactorColumns(): array
    {
        $encrypter = Fortify::currentEncrypter();

        return [
            'two_factor_secret' => $encrypter->encrypt(self::TEST_TOTP_SECRET),
            'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(
                array_map(fn () => RecoveryCode::generate(), range(1, 8)),
            )),
        ];
    }
}
