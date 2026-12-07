<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Tool;
use App\Models\ToolRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ToolRole>
 */
class ToolRoleFactory extends Factory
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
            'role' => Role::Frontend,
        ];
    }
}
