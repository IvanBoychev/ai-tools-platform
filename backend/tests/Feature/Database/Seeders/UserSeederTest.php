<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        ];
    }

    #[DataProvider('seededUsers')]
    public function test_creates_the_user_with_the_expected_name_role_and_seed_password(string $name, string $email, string $role): void
    {
        $this->seed(UserSeeder::class);

        $this->assertDatabaseHas('users', ['name' => $name, 'email' => $email, 'role' => $role]);
        $this->assertTrue(Hash::check('password', User::where('email', $email)->firstOrFail()->password));
    }

    public function test_creates_exactly_one_user_per_role(): void
    {
        $this->seed(UserSeeder::class);

        $roles = DB::table('users')->pluck('role')->all();

        $this->assertEqualsCanonicalizing(['owner', 'backend', 'frontend', 'pm', 'qa', 'designer'], $roles);
    }

    public function test_running_twice_still_leaves_exactly_six_users(): void
    {
        $this->seed(UserSeeder::class);

        $this->seed(UserSeeder::class);

        $this->assertDatabaseCount('users', 6);
    }

    public function test_rerunning_restores_a_changed_name_and_role(): void
    {
        $this->seed(UserSeeder::class);
        User::where('email', 'ivan@admin.local')->firstOrFail()
            ->forceFill(['name' => 'Changed Name', 'role' => 'qa'])
            ->save();

        $this->seed(UserSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'ivan@admin.local', 'name' => 'Иван Иванов', 'role' => 'owner']);
        $this->assertDatabaseCount('users', 6);
    }

    public function test_refuses_to_run_in_production_and_creates_no_users(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $seeder = $this->app->make(UserSeeder::class);

        // Call run() directly: `db:seed` asks for confirmation in production and, when
        // non-interactive, returns without running the seeder, so it would never throw.
        $this->assertThrows(
            fn () => $seeder->run(),
            RuntimeException::class,
            'UserSeeder creates accounts with a public password and must not run in production.',
        );

        // Back to the testing environment: LazilyRefreshDatabase refuses to migrate in production.
        $this->app->detectEnvironment(fn () => 'testing');
        $this->assertDatabaseCount('users', 0);
    }
}
