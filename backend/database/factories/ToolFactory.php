<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tool>
 */
class ToolFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->words(3, true),
            'url' => fake()->url(),
            'documentation_url' => null,
            'description' => fake()->sentence(),
            'usage' => fake()->paragraph(),
            'examples' => null,
        ];
    }

    /**
     * A tool whose creator was removed (or never set).
     */
    public function withoutCreator(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => null,
        ]);
    }

    /**
     * Recommend the tool for the given roles once it is created.
     */
    public function withRoles(Role ...$roles): static
    {
        return $this->afterCreating(function (Tool $tool) use ($roles): void {
            $tool->roles()->createMany(
                array_map(fn (Role $role) => ['role' => $role], $roles),
            );
        });
    }
}
