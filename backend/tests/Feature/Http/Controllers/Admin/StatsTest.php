<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

class StatsTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    public function test_every_status_is_present_even_with_no_tools(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();

        $this->actingAs($owner)->getJson('/api/admin/stats')
            ->assertOk()
            ->assertExactJson(['tools' => ['pending' => 0, 'approved' => 0, 'rejected' => 0]]);
    }

    public function test_it_counts_tools_by_status(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        Tool::factory()->count(3)->pending()->create();
        Tool::factory()->count(2)->approved()->create();
        Tool::factory()->rejected()->create();

        $this->actingAs($owner)->getJson('/api/admin/stats')
            ->assertOk()
            ->assertExactJson(['tools' => ['pending' => 3, 'approved' => 2, 'rejected' => 1]]);
    }

    public function test_the_counts_are_integers(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $this->toolWithStatus(ToolStatus::Pending);

        $counts = $this->actingAs($owner)->getJson('/api/admin/stats')->json('tools');

        foreach ($counts as $count) {
            $this->assertIsInt($count);
        }
    }
}
