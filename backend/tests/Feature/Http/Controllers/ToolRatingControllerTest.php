<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\AuditLog;
use App\Models\Tool;
use App\Models\ToolRating;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * `PUT` / `DELETE /api/tools/{tool}/rating` (Day 5, D3).
 */
class ToolRatingControllerTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    private const OWN_TOOL = 'Не можеш да оценяваш собствения си инструмент.';

    private const NOT_APPROVED = 'Инструментът още не е одобрен.';

    #[DataProvider('allRoles')]
    public function test_every_role_can_rate_an_approved_tool_of_someone_else(Role $role): void
    {
        $tool = Tool::factory()->create();
        $user = User::factory()->withRole($role)->create();

        $response = $this->actingAs($user)->putJson("/api/tools/{$tool->id}/rating", ['rating' => 4])->assertOk();

        $this->assertEquals(['average' => 4, 'count' => 1, 'mine' => 4], $response->json());
        $this->assertDatabaseHas('tool_ratings', ['tool_id' => $tool->id, 'user_id' => $user->id, 'rating' => 4]);
    }

    public function test_rating_again_updates_the_one_row(): void
    {
        $tool = Tool::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user)->putJson("/api/tools/{$tool->id}/rating", ['rating' => 2])->assertOk();

        $this->travel(5)->minutes();
        $response = $this->putJson("/api/tools/{$tool->id}/rating", ['rating' => 5])->assertOk();

        $this->assertSame(1, ToolRating::count());
        $this->assertEquals(['average' => 5, 'count' => 1, 'mine' => 5], $response->json());
        $row = ToolRating::sole();
        $this->assertSame(5, $row->rating);
        $this->assertTrue($row->updated_at->gt($row->created_at), 'updated_at moves, created_at stays');
    }

    public function test_the_same_rating_twice_is_not_an_error(): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create());
        $this->putJson("/api/tools/{$tool->id}/rating", ['rating' => 3])->assertOk();
        $this->putJson("/api/tools/{$tool->id}/rating", ['rating' => 3])->assertOk();

        $this->assertSame(1, ToolRating::count());
    }

    public function test_the_answer_counts_everyones_ratings_and_shows_only_the_callers_as_mine(): void
    {
        $tool = Tool::factory()->create();
        ToolRating::factory()->for($tool)->of(5)->create();
        ToolRating::factory()->for($tool)->of(4)->create();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->putJson("/api/tools/{$tool->id}/rating", ['rating' => 3])->assertOk();

        $this->assertEquals(['average' => 4, 'count' => 3, 'mine' => 3], $response->json());
    }

    public function test_delete_removes_only_the_callers_rating_and_returns_the_new_object(): void
    {
        $tool = Tool::factory()->create();
        $user = User::factory()->create();
        ToolRating::factory()->for($tool)->for($user, 'author')->of(1)->create();
        ToolRating::factory()->for($tool)->of(5)->create();

        $response = $this->actingAs($user)->deleteJson("/api/tools/{$tool->id}/rating")->assertOk();

        $this->assertEquals(['average' => 5, 'count' => 1, 'mine' => null], $response->json());
        $this->assertSame(1, ToolRating::count());
    }

    public function test_delete_is_idempotent_and_still_returns_the_object(): void
    {
        $tool = Tool::factory()->create();
        $this->actingAs(User::factory()->create());

        foreach ([1, 2] as $_) {
            $response = $this->deleteJson("/api/tools/{$tool->id}/rating")->assertOk();

            $this->assertSame(['average' => null, 'count' => 0, 'mine' => null], $response->json());
        }
    }

    #[DataProvider('allRoles')]
    public function test_the_author_cannot_rate_or_unrate_their_own_tool(Role $role): void
    {
        $author = User::factory()->withRole($role)->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $author);

        $this->actingAs($author);

        $this->putJson("/api/tools/{$tool->id}/rating", ['rating' => 5])
            ->assertForbidden()
            ->assertJsonPath('message', self::OWN_TOOL);
        $this->deleteJson("/api/tools/{$tool->id}/rating")
            ->assertForbidden()
            ->assertJsonPath('message', self::OWN_TOOL);
        $this->assertSame(0, ToolRating::count());
    }

    public function test_the_author_is_told_so_before_the_tool_status_is_checked(): void
    {
        $author = User::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending, $author);

        $this->actingAs($author)->putJson("/api/tools/{$tool->id}/rating", ['rating' => 5])
            ->assertForbidden()
            ->assertJsonPath('message', self::OWN_TOOL);
    }

    public function test_the_owner_can_rate_someone_elses_tool_but_not_their_own(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $others = $this->toolWithStatus(ToolStatus::Approved);
        $own = $this->toolWithStatus(ToolStatus::Approved, $owner);

        $this->actingAs($owner);

        $this->putJson("/api/tools/{$others->id}/rating", ['rating' => 1])->assertOk();
        $this->putJson("/api/tools/{$own->id}/rating", ['rating' => 5])->assertForbidden();
    }

    public function test_a_tool_whose_creator_was_removed_can_be_rated(): void
    {
        $tool = Tool::factory()->withoutCreator()->create();

        $this->actingAs(User::factory()->create())
            ->putJson("/api/tools/{$tool->id}/rating", ['rating' => 3])
            ->assertOk();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidRatings(): array
    {
        return [
            'zero' => [0],
            'six' => [6],
            'negative' => [-1],
            'decimal' => [3.5],
            'a string "5"' => ['5'], // only a JSON number is a rating (`integer:strict`)
            'a string "abc"' => ['abc'],
            'true' => [true],
            'an array' => [[5]],
            'null' => [null],
            'empty string' => [''],
            'huge' => [PHP_INT_MAX],
        ];
    }

    #[DataProvider('invalidRatings')]
    public function test_an_invalid_rating_is_422_on_the_rating_field(mixed $rating): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create())
            ->putJson("/api/tools/{$tool->id}/rating", ['rating' => $rating])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rating');

        $this->assertSame(0, ToolRating::count());
    }

    public function test_a_missing_rating_is_422_in_bulgarian(): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create())
            ->putJson("/api/tools/{$tool->id}/rating")
            ->assertUnprocessable()
            ->assertJsonPath('errors.rating.0', 'Полето „Оценка“ е задължително.');
    }

    public function test_a_rating_out_of_range_says_so_in_bulgarian(): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create())
            ->putJson("/api/tools/{$tool->id}/rating", ['rating' => 6])
            ->assertJsonPath('errors.rating.0', 'Полето „Оценка“ трябва да е между 1 и 5.');
    }

    #[DataProvider('validRatings')]
    public function test_every_whole_star_from_1_to_5_is_accepted(int $rating): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create())
            ->putJson("/api/tools/{$tool->id}/rating", ['rating' => $rating])
            ->assertOk();

        $this->assertSame($rating, ToolRating::sole()->rating);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function validRatings(): array
    {
        return [1 => [1], 2 => [2], 3 => [3], 4 => [4], 5 => [5]];
    }

    public function test_extra_fields_cannot_change_who_rates_or_what_is_rated(): void
    {
        $tool = Tool::factory()->create();
        $other = Tool::factory()->create();
        $victim = User::factory()->create();
        $caller = User::factory()->create();

        $this->actingAs($caller)->putJson("/api/tools/{$tool->id}/rating", [
            'rating' => 4,
            'user_id' => $victim->id,
            'tool_id' => $other->id,
            'created_at' => '2020-01-01 00:00:00',
            'id' => 999,
        ])->assertOk();

        $row = ToolRating::sole();
        $this->assertSame($caller->id, $row->user_id);
        $this->assertSame($tool->id, $row->tool_id);
        $this->assertNotSame(999, $row->id);
        $this->assertTrue($row->created_at->isToday(), 'created_at is set by the server');
    }

    #[DataProvider('notApprovedStatuses')]
    public function test_a_tool_the_owner_can_see_but_that_is_not_approved_is_422(ToolStatus $status): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = $this->toolWithStatus($status);

        $this->actingAs($owner)->putJson("/api/tools/{$tool->id}/rating", ['rating' => 5])
            ->assertUnprocessable()
            ->assertExactJson(['message' => self::NOT_APPROVED, 'errors' => ['tool' => [self::NOT_APPROVED]]]);

        $this->assertSame(0, ToolRating::count());
    }

    /**
     * @return array<string, array{ToolStatus}>
     */
    public static function notApprovedStatuses(): array
    {
        return ['pending' => [ToolStatus::Pending], 'rejected' => [ToolStatus::Rejected]];
    }

    public function test_the_not_approved_check_comes_before_the_body_is_validated(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = $this->toolWithStatus(ToolStatus::Pending);

        // An invalid body on a not approved tool: the tool is what the answer is about.
        $this->actingAs($owner)->putJson("/api/tools/{$tool->id}/rating", ['rating' => 99])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tool')
            ->assertJsonMissingValidationErrors('rating');
    }

    public function test_taking_a_rating_back_is_allowed_on_a_tool_that_is_not_approved(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = Tool::factory()->create();
        ToolRating::factory()->for($tool)->for($owner, 'author')->of(2)->create();
        $tool->forceFill(['status' => ToolStatus::Pending])->save(); // an edit sent it back to review

        ToolRating::factory()->for($tool)->of(5)->create(); // someone else's, kept

        $response = $this->actingAs($owner)->deleteJson("/api/tools/{$tool->id}/rating")->assertOk();

        $this->assertSame(1, ToolRating::count(), 'only the owner\'s own rating went');
        // "Kept, not shown" (D3): no numbers for a tool that is not approved, the same `null` as `rating` in the
        // tool resource (security review of Stage 4a, L1).
        $this->assertSame('null', $response->getContent());
        $response->assertHeader('Content-Type', 'application/json');
    }

    public function test_ratings_are_kept_while_a_tool_waits_for_review_and_count_again_once_it_is_approved(): void
    {
        $author = User::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $author);
        ToolRating::factory()->for($tool)->of(5)->create();
        ToolRating::factory()->for($tool)->of(3)->create();
        $reader = User::factory()->create();

        $tool->forceFill(['status' => ToolStatus::Pending])->save();

        $this->assertSame(2, ToolRating::count(), 'kept');
        $this->actingAs($author)->getJson("/api/tools/{$tool->id}")->assertJsonPath('rating', null);
        // ... and not accepted: the reader cannot even see the tool.
        $this->actingAs($reader)->putJson("/api/tools/{$tool->id}/rating", ['rating' => 1])->assertNotFound();

        $tool->forceFill(['status' => ToolStatus::Approved])->save();

        $rating = $this->actingAs($reader)->getJson("/api/tools/{$tool->id}")->json('rating');
        $this->assertEquals(['average' => 4, 'count' => 2, 'mine' => null], $rating);
    }

    public function test_rating_is_not_audited_and_does_not_touch_the_tool(): void
    {
        $tool = Tool::factory()->create();
        $before = $tool->fresh()->updated_at;
        $this->travel(2)->hours();

        $this->actingAs(User::factory()->create());
        $this->putJson("/api/tools/{$tool->id}/rating", ['rating' => 5])->assertOk();
        $this->deleteJson("/api/tools/{$tool->id}/rating")->assertOk();

        $this->assertSame(0, AuditLog::count());
        // `updated_at` is the version the owner's approve/reject is checked against (409): it must not move.
        $this->assertTrue($tool->fresh()->updated_at->equalTo($before));
    }

    public function test_a_guest_gets_401(): void
    {
        $tool = Tool::factory()->create();

        $this->putJson("/api/tools/{$tool->id}/rating", ['rating' => 5])->assertUnauthorized();
        $this->deleteJson("/api/tools/{$tool->id}/rating")->assertUnauthorized();
    }

    // --- throttle -------------------------------------------------------------------------------------------

    public function test_rating_writes_are_limited_to_30_a_minute_per_user_across_put_and_delete_with_a_bulgarian_429(): void
    {
        $tool = Tool::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user);
        foreach (range(1, 30) as $n) {
            $this->putJson("/api/tools/{$tool->id}/rating", ['rating' => ($n % 5) + 1])->assertOk();
        }

        // PUT and DELETE share one bucket: the 31st write is refused whichever verb it is.
        $response = $this->deleteJson("/api/tools/{$tool->id}/rating")->assertStatus(429);

        $this->assertMatchesRegularExpression('/^Твърде много опити\. Опитайте отново след \d+ сек\.$/u', $response->json('message'));
        $this->assertNotNull($response->headers->get('Retry-After'));
        $this->assertSame(1, ToolRating::count(), 'the refused DELETE removed nothing');

        // Another user is not affected, and reading is not throttled.
        $this->actingAs(User::factory()->create())->putJson("/api/tools/{$tool->id}/rating", ['rating' => 5])->assertOk();
        $this->actingAs($user)->getJson("/api/tools/{$tool->id}")->assertOk();
    }
}
