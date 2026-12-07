<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Http\Resources\RatingSummaryResource;
use App\Models\Tool;
use App\Models\ToolRating;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * `rating: { average, count, mine }` on the tool list and the tool detail (Day 5, D3).
 */
class ToolRatingSummaryTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    /**
     * @param  list<int>  $ratings  one rating per new user
     */
    private function ratedTool(array $ratings, ?Tool $tool = null): Tool
    {
        $tool ??= Tool::factory()->create();

        foreach ($ratings as $rating) {
            ToolRating::factory()->for($tool)->of($rating)->create();
        }

        return $tool;
    }

    public function test_a_tool_nobody_rated_has_a_null_average_and_a_zero_count(): void
    {
        $tool = Tool::factory()->create();
        $viewer = User::factory()->create();

        $this->actingAs($viewer);

        $expected = ['average' => null, 'count' => 0, 'mine' => null];
        $this->assertSame($expected, $this->getJson("/api/tools/{$tool->id}")->json('rating'));
        $this->assertSame($expected, $this->getJson('/api/tools')->json('data.0.rating'));
    }

    public function test_the_average_has_one_decimal_and_count_and_mine_are_right(): void
    {
        $tool = $this->ratedTool([5, 4, 4]);
        $viewer = User::factory()->create();
        ToolRating::factory()->for($tool)->for($viewer, 'author')->of(4)->create(); // (5 + 4 + 4 + 4) / 4 = 4.25 → 4.3

        $rating = $this->actingAs($viewer)->getJson("/api/tools/{$tool->id}")->json('rating');

        $this->assertEquals(['average' => 4.3, 'count' => 4, 'mine' => 4], $rating);
        $this->assertSame(4.3, $rating['average'], 'a float with one decimal, not a string');
    }

    public function test_the_average_rounds_to_one_decimal(): void
    {
        $this->assertSame(4.3, $this->averageOf([5, 4, 4]));
        $this->assertSame(2.7, $this->averageOf([3, 3, 2]));   // 2.666...
        $this->assertSame(1.0, $this->averageOf([1, 1]));
        $this->assertSame(5.0, $this->averageOf([5]));
    }

    /**
     * @param  list<int>  $ratings
     */
    private function averageOf(array $ratings): float
    {
        $tool = $this->ratedTool($ratings);

        return $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}")->json('rating.average');
    }

    public function test_mine_is_the_callers_own_rating_and_null_for_someone_who_did_not_rate(): void
    {
        $tool = $this->ratedTool([2]);
        $rater = User::factory()->create();
        ToolRating::factory()->for($tool)->for($rater, 'author')->of(5)->create();

        $this->assertSame(5, $this->actingAs($rater)->getJson("/api/tools/{$tool->id}")->json('rating.mine'));
        $this->assertNull($this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}")->json('rating.mine'));
    }

    public function test_the_list_and_the_detail_carry_the_same_rating_object(): void
    {
        $tool = $this->ratedTool([5, 3, 3]);
        $viewer = User::factory()->create();
        ToolRating::factory()->for($tool)->for($viewer, 'author')->of(1)->create();

        $this->actingAs($viewer);

        $this->assertSame(
            $this->getJson("/api/tools/{$tool->id}")->json('rating'),
            $this->getJson('/api/tools')->json('data.0.rating'),
        );
    }

    public function test_each_tool_in_a_list_gets_its_own_numbers(): void
    {
        $five = $this->ratedTool([5, 5]);
        $one = $this->ratedTool([1]);
        $none = Tool::factory()->create();

        $byId = collect($this->actingAs(User::factory()->create())->getJson('/api/tools')->json('data'))->keyBy('id');

        $this->assertEquals(['average' => 5, 'count' => 2, 'mine' => null], $byId[$five->id]['rating']);
        $this->assertEquals(['average' => 1, 'count' => 1, 'mine' => null], $byId[$one->id]['rating']);
        $this->assertEquals(['average' => null, 'count' => 0, 'mine' => null], $byId[$none->id]['rating']);
    }

    public function test_the_ratings_of_a_removed_user_still_count(): void
    {
        $tool = $this->ratedTool([5]);
        $leaver = User::factory()->create();
        ToolRating::factory()->for($tool)->for($leaver, 'author')->of(3)->create();

        $leaver->delete();

        $rating = $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}")->json('rating');
        $this->assertEquals(['average' => 4, 'count' => 2, 'mine' => null], $rating);
    }

    public function test_ratings_do_not_leak_between_tools(): void
    {
        $this->ratedTool([1, 1, 1]);
        $tool = $this->ratedTool([5]);

        $rating = $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}")->json('rating');

        $this->assertEquals(['average' => 5, 'count' => 1, 'mine' => null], $rating);
    }

    public function test_a_tool_that_is_not_approved_has_rating_null_in_the_profile_list_and_the_detail(): void
    {
        $author = User::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $author);
        $this->ratedTool([5, 4], $tool);
        $tool->forceFill(['status' => ToolStatus::Pending])->save();

        $this->actingAs($author);

        $this->assertNull($this->getJson('/api/tools?mine=1')->json('data.0.rating'));
        $this->assertNull($this->getJson("/api/tools/{$tool->id}")->json('rating'));
        $this->assertArrayHasKey('rating', $this->getJson("/api/tools/{$tool->id}")->json());
    }

    public function test_a_tool_the_caller_just_saved_carries_the_rating_too(): void
    {
        // create and update answer with `ToolResource`, which needs the same attributes.
        $owner = User::factory()->withRole(Role::Owner)->create();

        $created = $this->postTool($owner, $this->validToolPayload())->assertCreated();

        $this->assertSame(['average' => null, 'count' => 0, 'mine' => null], $created->json('rating'));
    }

    public function test_the_resource_refuses_a_tool_loaded_without_the_summary(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ratings_avg_rating');

        (new RatingSummaryResource(Tool::factory()->create()))->toArray(Request::create('/'));
    }

    public function test_the_list_runs_the_same_number_of_queries_for_one_tool_and_for_a_full_page(): void
    {
        $viewer = User::factory()->create();
        $this->ratedTool([5, 4, 3]);
        $this->warmUp($viewer);

        $oneSql = $this->queriesOf(fn () => $this->actingAs($viewer)->getJson('/api/tools')->assertOk());
        $one = count($oneSql);

        // 11 more tools, each with ratings (one of them by the viewer): a page of 12.
        foreach (range(1, 11) as $_) {
            $tool = $this->ratedTool([5, 2, 3]);
            ToolRating::factory()->for($tool)->for($viewer, 'author')->create();
        }

        $fullSql = $this->queriesOf(fn () => $this->actingAs($viewer)->getJson('/api/tools')->assertOk());
        $full = count($fullSql);

        $this->assertCount(12, $this->getJson('/api/tools')->json('data'));
        $this->assertSame($one, $full, "A query per row is back.\n1 tool:\n".implode("\n", $oneSql)."\n\n12 tools:\n".implode("\n", $fullSql));
    }

    public function test_the_detail_runs_a_constant_number_of_queries_however_many_ratings_there_are(): void
    {
        $viewer = User::factory()->create();
        $tool = $this->ratedTool([5]);
        $this->warmUp($viewer);

        $few = $this->queriesOf(fn () => $this->actingAs($viewer)->getJson("/api/tools/{$tool->id}")->assertOk());

        $this->ratedTool([1, 2, 3, 4, 5, 1, 2, 3, 4, 5], $tool);

        $many = $this->queriesOf(fn () => $this->actingAs($viewer)->getJson("/api/tools/{$tool->id}")->assertOk());

        $this->assertSame(count($few), count($many), "Few ratings:\n".implode("\n", $few)."\n\nMany:\n".implode("\n", $many));
    }

    /**
     * One throwaway request: the first one of a test also reads the 2FA policy setting, which is then cached
     * (a miss is one query, once). The counts below must compare like with like.
     */
    private function warmUp(User $viewer): void
    {
        $this->actingAs($viewer)->getJson('/api/tools')->assertOk();
    }

    /**
     * The SQL the callback ran.
     *
     * @return list<string>
     */
    private function queriesOf(callable $request): array
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $request();

        return $queries;
    }
}
