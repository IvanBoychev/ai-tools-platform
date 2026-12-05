<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;
use RuntimeException;

class UserSeeder extends Seeder
{
    /**
     * Public password for every seed account. Local development only.
     */
    private const SEED_PASSWORD = 'password';

    /**
     * Fixed TOTP secret of the seeded owner, so the e2e tests (and a developer's authenticator app)
     * can compute the same codes on every machine. Public, like the password: it protects nothing
     * and the seeder refuses to run outside `local` and `testing`. Base32.
     */
    public const OWNER_TOTP_SECRET = 'AITOOLSDEVOWNER2';

    /**
     * Create (or update) the seeded users. Safe to run repeatedly: every run puts each user back
     * into the same known 2FA state (the owner has the fixed secret, everyone else has none).
     */
    public function run(): void
    {
        // Not just "not production": the owner's 2FA secret is public, so any environment that
        // is not a developer machine or a test run (staging included) must refuse.
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('UserSeeder creates accounts with a public password and a public 2FA secret and runs only in the local and testing environments.');
        }

        foreach ($this->users() as $attributes) {
            // firstOrNew + forceFill instead of updateOrCreate: `role` is not mass-assignable,
            // and a new row inserted without it would violate the NOT NULL column.
            $user = User::firstOrNew(['email' => $attributes['email']])
                ->forceFill([
                    'name' => $attributes['name'],
                    'password' => self::SEED_PASSWORD,
                    'role' => $attributes['role'],
                    'email_verified_at' => now(),
                ]);

            $this->applyTwoFactor($user);
            $user->save();
        }
    }

    /**
     * The owner has a confirmed 2FA (the owner role always needs one); nobody else has any.
     * An existing confirmation and recovery codes of the owner are kept, so re-seeding does not
     * invalidate codes the developer wrote down.
     */
    private function applyTwoFactor(User $user): void
    {
        if ($user->role !== Role::Owner) {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ]);

            return;
        }

        $encrypter = Fortify::currentEncrypter();

        $user->forceFill([
            'two_factor_secret' => $encrypter->encrypt(self::OWNER_TOTP_SECRET),
            'two_factor_recovery_codes' => $user->two_factor_recovery_codes ?? $encrypter->encrypt(json_encode(
                array_map(fn () => RecoveryCode::generate(), range(1, 8)),
            )),
            'two_factor_confirmed_at' => $user->two_factor_confirmed_at ?? now(),
        ]);
    }

    /**
     * @return list<array{name: string, email: string, role: Role}>
     */
    private function users(): array
    {
        return [
            ['name' => 'Иван Иванов', 'email' => 'ivan@admin.local', 'role' => Role::Owner],
            ['name' => 'Елена Петрова', 'email' => 'elena@frontend.local', 'role' => Role::Frontend],
            ['name' => 'Петър Георгиев', 'email' => 'petar@backend.local', 'role' => Role::Backend],
            ['name' => 'Мария Димитрова', 'email' => 'maria@pm.local', 'role' => Role::Pm],
            ['name' => 'Георги Николов', 'email' => 'georgi@qa.local', 'role' => Role::Qa],
            ['name' => 'Николета Стоянова', 'email' => 'nikoleta@designer.local', 'role' => Role::Designer],
            // For the 2FA flow tests (enable, disable, reset): no 2FA at seed time.
            ['name' => 'Тодор Тестов', 'email' => 'twofa@qa.local', 'role' => Role::Qa],
        ];
    }
}
