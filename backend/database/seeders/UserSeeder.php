<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    /**
     * Public password for every seed account. Local development only.
     */
    private const SEED_PASSWORD = 'password';

    /**
     * Create (or update) one test user per role. Safe to run repeatedly.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('UserSeeder creates accounts with a public password and must not run in production.');
        }

        foreach ($this->users() as $attributes) {
            // firstOrNew + forceFill instead of updateOrCreate: `role` is not mass-assignable,
            // and a new row inserted without it would violate the NOT NULL column.
            User::firstOrNew(['email' => $attributes['email']])
                ->forceFill([
                    'name' => $attributes['name'],
                    'password' => self::SEED_PASSWORD,
                    'role' => $attributes['role'],
                    'email_verified_at' => now(),
                ])
                ->save();
        }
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
        ];
    }
}
