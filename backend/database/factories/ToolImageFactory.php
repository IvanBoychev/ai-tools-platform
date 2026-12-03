<?php

namespace Database\Factories;

use App\Models\Tool;
use App\Models\ToolImage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ToolImage>
 */
class ToolImageFactory extends Factory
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
            'path' => fn (array $attributes) => 'tools/'.$attributes['tool_id'].'/'.Str::random(20).'.png',
            'original_name' => fake()->word().'.png',
            'size' => fake()->numberBetween(10_000, 4_000_000),
            'sort_order' => 0,
        ];
    }
}
