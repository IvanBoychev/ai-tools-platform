<?php

namespace Tests\Feature\Models;

use App\Models\Tool;
use App\Models\ToolComment;
use App\Models\ToolRating;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The tables behind ratings and comments (Day 5, Stage 4a): what the foreign keys and indexes guarantee,
 * independent of the endpoints.
 */
class ToolFeedbackModelsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_deleting_a_tool_deletes_its_ratings_and_comments(): void
    {
        $tool = Tool::factory()->create();
        $other = Tool::factory()->create();
        ToolRating::factory()->count(2)->for($tool)->create();
        ToolComment::factory()->count(2)->for($tool)->create();
        $keptRating = ToolRating::factory()->for($other)->create();
        $keptComment = ToolComment::factory()->for($other)->create();

        $tool->delete();

        $this->assertSame([$keptRating->id], ToolRating::pluck('id')->all());
        $this->assertSame([$keptComment->id], ToolComment::pluck('id')->all());
    }

    public function test_deleting_a_user_keeps_their_ratings_and_comments_without_an_author(): void
    {
        // The same rule as for their tools (`tools.user_id` is nullOnDelete): the content stays.
        $user = User::factory()->create();
        $rating = ToolRating::factory()->for($user, 'author')->create();
        $comment = ToolComment::factory()->for($user, 'author')->create(['body' => 'Остава след мен.']);

        $user->delete();

        $this->assertNull($rating->fresh()->user_id);
        $this->assertNull($comment->fresh()->user_id);
        $this->assertNull($comment->fresh()->author);
        $this->assertSame('Остава след мен.', $comment->fresh()->body);
    }

    public function test_a_user_can_have_only_one_rating_per_tool(): void
    {
        $rating = ToolRating::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        ToolRating::factory()->create(['tool_id' => $rating->tool_id, 'user_id' => $rating->user_id]);
    }

    public function test_several_ratings_of_removed_users_can_share_a_tool(): void
    {
        // NULL is never equal to NULL in a unique index, so removing two raters does not collide.
        $tool = Tool::factory()->create();
        ToolRating::factory()->for($tool)->create(['user_id' => null]);
        ToolRating::factory()->for($tool)->create(['user_id' => null]);

        $this->assertSame(2, $tool->ratings()->count());
    }

    public function test_the_same_user_can_rate_different_tools(): void
    {
        $user = User::factory()->create();
        ToolRating::factory()->count(2)->for($user, 'author')->create();

        $this->assertSame(2, ToolRating::where('user_id', $user->id)->count());
    }

    public function test_the_database_rejects_a_rating_outside_1_to_5(): void
    {
        // Laravel has no Blueprint CHECK and SQLite cannot add one afterwards: the constraint exists on MySQL
        // (CI) only, where this test runs. On SQLite the request validation is the guard.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The CHECK constraint is created on MySQL only.');
        }

        foreach ([0, 6] as $invalid) {
            try {
                ToolRating::factory()->create(['rating' => $invalid]);
                $this->fail("A rating of {$invalid} was stored.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('tool_ratings_rating_between_1_and_5', $e->getMessage());
            }
        }
    }

    public function test_a_comment_is_edited_only_when_edited_at_is_set(): void
    {
        $this->assertFalse(ToolComment::factory()->create()->isEdited());
        $this->assertTrue(ToolComment::factory()->edited()->create()->isEdited());
    }

    public function test_a_comment_is_written_by_its_author_and_never_by_nobody(): void
    {
        $author = User::factory()->create();
        $comment = ToolComment::factory()->for($author, 'author')->create();
        $orphan = ToolComment::factory()->withoutAuthor()->create();

        $this->assertTrue($comment->isWrittenBy($author));
        $this->assertFalse($comment->isWrittenBy(User::factory()->create()));
        $this->assertFalse($orphan->isWrittenBy($author));
    }

    public function test_only_the_body_of_a_comment_is_mass_assignable(): void
    {
        $other = User::factory()->create();
        $tool = Tool::factory()->create();

        $comment = new ToolComment([
            'body' => 'Текст',
            'user_id' => $other->id,
            'tool_id' => $tool->id,
            'edited_at' => now(),
            'created_at' => now()->subYear(),
        ]);

        $this->assertSame(['body' => 'Текст'], $comment->getAttributes());
    }
}
