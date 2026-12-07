<?php

namespace Database\Factories;

use App\Models\Tool;
use App\Models\ToolComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ToolComment>
 */
class ToolCommentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tool_id' => Tool::factory(),
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
            'edited_at' => null,
        ];
    }

    /**
     * Changed after it was posted.
     */
    public function edited(): static
    {
        return $this->state(fn (array $attributes) => ['edited_at' => now()]);
    }

    /**
     * Its author was removed.
     */
    public function withoutAuthor(): static
    {
        return $this->state(fn (array $attributes) => ['user_id' => null]);
    }
}
