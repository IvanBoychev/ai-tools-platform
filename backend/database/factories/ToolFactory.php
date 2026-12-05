<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\ToolStatus;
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
            // Approved by default, so tests about other things see the tool without extra setup.
            // (The database default is `pending`: a row inserted without a status stays hidden.)
            'status' => ToolStatus::Approved,
        ];
    }

    /**
     * Waiting for the owner's review.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ToolStatus::Pending,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'rejection_reason' => null,
        ]);
    }

    /**
     * Approved by an owner.
     */
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ToolStatus::Approved,
            'reviewed_by' => User::factory()->withRole(Role::Owner),
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ]);
    }

    /**
     * Rejected by an owner, with the reason the author sees.
     */
    public function rejected(string $reason = 'Не отговаря на изискванията.'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ToolStatus::Rejected,
            'reviewed_by' => User::factory()->withRole(Role::Owner),
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ]);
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
