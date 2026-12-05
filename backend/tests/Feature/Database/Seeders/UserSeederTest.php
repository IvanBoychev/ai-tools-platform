<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Fortify;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function seededUsers(): array
    {
        return [
            'owner' => ['Иван Иванов', 'ivan@admin.local', 'owner'],
            'frontend' => ['Елена Петрова', 'elena@frontend.local', 'frontend'],
            'backend' => ['Петър Георгиев', 'petar@backend.local', 'backend'],
            'pm' => ['Мария Димитрова', 'maria@pm.local', 'pm'],
            'qa' => ['Георги Николов', 'georgi@qa.local', 'qa'],
            'designer' => ['Николета Стоянова', 'nikoleta@designer.local', 'designer'],
            '2fa test user' => ['Тодор Тестов', 'twofa@qa.local', 'qa'],
        ];
    }

    #[DataProvider('seededUsers')]
    public function test_creates_the_user_with_the_expected_name_role_and_seed_password(string $name, string $email, string $role): void
    {
        $this->seed(UserSeeder::class);

        $this->assertDatabaseHas('users', ['name' => $name, 'email' => $email, 'role' => $role]);
        $this->assertTrue(Hash::check('password', User::where('email', $email)->firstOrFail()->password));
    }

    public function test_creates_one_user_per_role_plus_the_2fa_test_user(): void
    {
        $this->seed(UserSeeder::class);

        $roles = DB::table('users')->pluck('role')->all();

        $this->assertEqualsCanonicalizing(['owner', 'backend', 'frontend', 'pm', 'qa', 'designer', 'qa'], $roles);
    }

    public function test_running_twice_still_leaves_exactly_seven_users(): void
    {
        $this->seed(UserSeeder::class);

        $this->seed(UserSeeder::class);

        $this->assertDatabaseCount('users', 7);
    }

    public function test_rerunning_restores_a_changed_name_and_role(): void
    {
        $this->seed(UserSeeder::class);
        User::where('email', 'ivan@admin.local')->firstOrFail()
            ->forceFill(['name' => 'Changed Name', 'role' => 'qa'])
            ->save();

        $this->seed(UserSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'ivan@admin.local', 'name' => 'Иван Иванов', 'role' => 'owner']);
        $this->assertDatabaseCount('users', 7);
    }

    public function test_the_owner_has_a_confirmed_2fa_with_the_fixed_dev_secret(): void
    {
        $this->seed(UserSeeder::class);

        $owner = User::where('email', 'ivan@admin.local')->firstOrFail();

        $this->assertTrue($owner->hasEnabledTwoFactorAuthentication());
        $this->assertSame(UserSeeder::OWNER_TOTP_SECRET, Fortify::currentEncrypter()->decrypt($owner->two_factor_secret));
        $this->assertCount(8, $owner->recoveryCodes());
    }

    public function test_nobody_else_has_any_2fa_data(): void
    {
        $this->seed(UserSeeder::class);

        $this->assertSame(1, User::whereNotNull('two_factor_secret')->count());
        $this->assertSame(0, User::where('email', '!=', 'ivan@admin.local')
            ->where(fn ($query) => $query->whereNotNull('two_factor_secret')
                ->orWhereNotNull('two_factor_recovery_codes')
                ->orWhereNotNull('two_factor_confirmed_at'))
            ->count());
    }

    public function test_rerunning_keeps_the_owners_recovery_codes_and_clears_a_2fa_set_up_by_hand(): void
    {
        $this->seed(UserSeeder::class);
        $codesBefore = User::where('email', 'ivan@admin.local')->firstOrFail()->recoveryCodes();
        User::where('email', 'elena@frontend.local')->firstOrFail()
            ->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])
            ->save();

        $this->seed(UserSeeder::class);

        $this->assertSame($codesBefore, User::where('email', 'ivan@admin.local')->firstOrFail()->recoveryCodes());
        $this->assertFalse(User::where('email', 'elena@frontend.local')->firstOrFail()->hasAnyTwoFactorData());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenEnvironments(): array
    {
        return ['production' => ['production'], 'staging' => ['staging'], 'any other name' => ['demo']];
    }

    #[DataProvider('forbiddenEnvironments')]
    public function test_refuses_to_run_outside_local_and_testing_and_creates_no_users(string $environment): void
    {
        $this->app->detectEnvironment(fn () => $environment);
        $seeder = $this->app->make(UserSeeder::class);

        // Call run() directly: `db:seed` asks for confirmation in production and, when
        // non-interactive, returns without running the seeder, so it would never throw.
        $this->assertThrows(
            fn () => $seeder->run(),
            RuntimeException::class,
            'UserSeeder creates accounts with a public password and a public 2FA secret and runs only in the local and testing environments.',
        );

        // Back to the testing environment: LazilyRefreshDatabase refuses to migrate in production.
        $this->app->detectEnvironment(fn () => 'testing');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_runs_in_the_local_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->app->make(UserSeeder::class)->run();

        $this->app->detectEnvironment(fn () => 'testing');
        $this->assertDatabaseCount('users', 7);
    }
}
