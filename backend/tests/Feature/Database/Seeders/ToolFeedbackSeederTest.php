<?php

namespace Tests\Feature\Database\Seeders;

use App\Enums\ToolStatus;
use App\Models\Tool;
use App\Models\ToolComment;
use App\Models\ToolRating;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ToolFeedbackSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ToolFeedbackSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_it_seeds_ratings_and_comments_from_several_users(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThanOrEqual(15, ToolRating::count());
        $this->assertGreaterThanOrEqual(8, ToolComment::count());
        $this->assertGreaterThanOrEqual(4, ToolRating::distinct('user_id')->count('user_id'));
        $this->assertGreaterThanOrEqual(4, ToolComment::distinct('user_id')->count('user_id'));
        $this->assertSame(0, ToolRating::whereNotBetween('rating', [1, 5])->count());
    }

    public function test_only_approved_tools_get_ratings_and_comments(): void
    {
        $this->seed(DatabaseSeeder::class);

        $notApproved = Tool::where('status', '!=', ToolStatus::Approved)->pluck('id');
        $this->assertGreaterThanOrEqual(4, $notApproved->count(), 'the seeded pending and rejected tools exist');

        $this->assertSame(0, ToolRating::whereIn('tool_id', $notApproved)->count());
        $this->assertSame(0, ToolComment::whereIn('tool_id', $notApproved)->count());
    }

    public function test_nobody_rates_their_own_tool_and_every_row_belongs_to_a_seeded_user(): void
    {
        $this->seed(DatabaseSeeder::class);

        $ownRatings = ToolRating::query()->join('tools', 'tools.id', '=', 'tool_ratings.tool_id')
            ->whereColumn('tools.user_id', 'tool_ratings.user_id')->count();

        $this->assertSame(0, $ownRatings);
        $this->assertSame(0, ToolRating::whereNull('user_id')->count() + ToolComment::whereNull('user_id')->count());
    }

    public function test_the_seeded_two_factor_test_user_is_not_used(): void
    {
        $this->seed(DatabaseSeeder::class);

        $twoFa = User::where('email', 'twofa@qa.local')->firstOrFail();

        $this->assertSame(0, ToolRating::where('user_id', $twoFa->id)->count());
        $this->assertSame(0, ToolComment::where('user_id', $twoFa->id)->count());
    }

    public function test_one_approved_tool_stays_empty_for_the_empty_state(): void
    {
        $this->seed(DatabaseSeeder::class);

        $testim = Tool::where('name', 'Testim')->firstOrFail();

        $this->assertSame(ToolStatus::Approved, $testim->status);
        $this->assertSame(0, $testim->ratings()->count());
        $this->assertSame(0, $testim->comments()->count());
    }

    public function test_the_comments_are_bulgarian_plain_text_of_a_sensible_length_and_dated_in_the_past(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (ToolComment::all() as $comment) {
            $this->assertMatchesRegularExpression('/\p{Cyrillic}/u', $comment->body);
            $this->assertLessThanOrEqual(1000, mb_strlen($comment->body));
            $this->assertSame($comment->body, trim($comment->body));
            $this->assertStringNotContainsString('<', $comment->body);
            $this->assertTrue($comment->created_at->isPast());
            $this->assertNull($comment->edited_at);
        }
    }

    public function test_the_seeded_data_shows_up_in_the_api(): void
    {
        $this->seed(DatabaseSeeder::class);
        $viewer = User::where('email', 'elena@frontend.local')->firstOrFail();
        $claude = Tool::where('name', 'Claude')->firstOrFail();

        $rating = $this->actingAs($viewer)->getJson("/api/tools/{$claude->id}")->json('rating');

        $this->assertSame(4, $rating['count']);
        $this->assertSame(4.8, $rating['average']); // (5 + 5 + 4 + 5) / 4 = 4.75
        $this->assertSame(5, $rating['mine']);
        $this->getJson("/api/tools/{$claude->id}/comments")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_running_it_twice_changes_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $ratings = ToolRating::orderBy('id')->get(['id', 'tool_id', 'user_id', 'rating', 'created_at'])->toArray();
        $comments = ToolComment::orderBy('id')->get(['id', 'tool_id', 'user_id', 'body', 'created_at'])->toArray();

        $this->seed(DatabaseSeeder::class);
        $this->seed(ToolFeedbackSeeder::class);

        $this->assertSame($ratings, ToolRating::orderBy('id')->get(['id', 'tool_id', 'user_id', 'rating', 'created_at'])->toArray());
        $this->assertSame($comments, ToolComment::orderBy('id')->get(['id', 'tool_id', 'user_id', 'body', 'created_at'])->toArray());
    }

    public function test_running_it_again_leaves_other_peoples_rows_alone_and_restores_a_changed_seeded_rating(): void
    {
        $this->seed(DatabaseSeeder::class);
        $elena = User::where('email', 'elena@frontend.local')->firstOrFail();
        $claude = Tool::where('name', 'Claude')->firstOrFail();
        $mine = ToolRating::where('tool_id', $claude->id)->where('user_id', $elena->id)->firstOrFail();
        $mine->forceFill(['rating' => 1])->save();
        $extra = ToolComment::factory()->for($claude)->create(['body' => 'Добавен от тест.']);

        $this->seed(ToolFeedbackSeeder::class);

        $this->assertSame(5, $mine->fresh()->rating, 'a seeded rating is put back');
        $this->assertTrue($extra->fresh()->exists, 'a comment somebody else added stays');
    }

    public function test_a_pending_tool_with_a_seeded_name_gets_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $claude = Tool::where('name', 'Claude')->firstOrFail();
        ToolRating::where('tool_id', $claude->id)->delete();
        ToolComment::where('tool_id', $claude->id)->delete();
        $claude->forceFill(['status' => ToolStatus::Pending])->save();

        $this->seed(ToolFeedbackSeeder::class);

        $this->assertSame(0, $claude->ratings()->count());
        $this->assertSame(0, $claude->comments()->count());
    }

    public function test_it_does_nothing_when_the_users_and_tools_are_missing(): void
    {
        $this->seed(ToolFeedbackSeeder::class);

        $this->assertSame(0, ToolRating::count());
        $this->assertSame(0, ToolComment::count());
    }

    public function test_it_refuses_to_run_in_production_and_creates_nothing(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $seeder = $this->app->make(ToolFeedbackSeeder::class);

        // Call run() directly: `db:seed` asks for confirmation in production and, when non-interactive,
        // returns without running the seeder, so it would never throw.
        $this->assertThrows(
            fn () => $seeder->run(),
            RuntimeException::class,
            'ToolFeedbackSeeder creates demo data and must not run in production.',
        );

        // Back to the testing environment: LazilyRefreshDatabase refuses to migrate in production.
        $this->app->detectEnvironment(fn () => 'testing');
        $this->assertDatabaseCount('tool_ratings', 0);
        $this->assertDatabaseCount('tool_comments', 0);
    }
}
