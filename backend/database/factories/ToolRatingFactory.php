<?php

namespace Database\Factories;

use App\Models\Tool;
use App\Models\ToolRating;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ToolRating>
 */
class ToolRatingFactory extends Factory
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
            'rating' => fake()->numberBetween(1, 5),
        ];
    }

    public function of(int $rating): static
    {
        return $this->state(fn (array $attributes) => ['rating' => $rating]);
    }
}
