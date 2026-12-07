<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\Tool;
use App\Models\ToolComment;
use App\Models\ToolRating;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * A tool the caller cannot see does not exist for the rating and comment routes either (Day 5, D4):
 * the same fixed 404 as a missing id, for the tool routes AND for the comment routes (`{comment}` only
 * resolves through a visible tool). Same rule as `ToolVisibilityTest`, for the six new routes.
 */
class ToolFeedbackVisibilityTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    private const NOT_FOUND = ['message' => 'Не е намерено.'];

    /**
     * Every new route, with a placeholder for the id and a valid body.
     *
     * @return array<string, array{string, string, array<string, mixed>}>
     */
    public static function endpoints(): array
    {
        return [
            'PUT rating' => ['PUT', '/api/tools/{tool}/rating', ['rating' => 4]],
            'DELETE rating' => ['DELETE', '/api/tools/{tool}/rating', []],
            'GET comments' => ['GET', '/api/tools/{tool}/comments', []],
            'POST comment' => ['POST', '/api/tools/{tool}/comments', ['body' => 'Здравейте']],
            'PATCH comment' => ['PATCH', '/api/comments/{comment}', ['body' => 'Поправка']],
            'DELETE comment' => ['DELETE', '/api/comments/{comment}', []],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('endpoints')]
    public function test_a_hidden_tool_is_the_same_404_as_a_missing_id_for_every_role_but_the_owner(string $method, string $uri, array $body): void
    {
        $hiddenTool = $this->toolWithStatus(ToolStatus::Pending);
        $commentOnIt = ToolComment::factory()->for($hiddenTool)->create();

        foreach (self::nonOwnerRoles() as [$role]) {
            $user = User::factory()->withRole($role)->create();

            $hidden = $this->actingAs($user)->json($method, $this->fill($uri, $hiddenTool->id, $commentOnIt->id), $body);
            $missing = $this->actingAs($user)->json($method, $this->fill($uri, 987654, 987654), $body);

            $hidden->assertNotFound()->assertExactJson(self::NOT_FOUND);
            $this->assertSame($missing->getContent(), $hidden->getContent(), "{$method} {$uri} as {$role->value}: hidden and missing must be byte-identical");
        }

        $this->assertSame(1, ToolComment::count(), 'nothing was changed');
        $this->assertSame(0, ToolRating::count());
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('endpoints')]
    public function test_a_rejected_tool_is_hidden_the_same_way(string $method, string $uri, array $body): void
    {
        $hiddenTool = $this->toolWithStatus(ToolStatus::Rejected);
        $commentOnIt = ToolComment::factory()->for($hiddenTool)->create();

        $this->actingAs(User::factory()->create())
            ->json($method, $this->fill($uri, $hiddenTool->id, $commentOnIt->id), $body)
            ->assertNotFound()
            ->assertExactJson(self::NOT_FOUND);
    }

    public function test_a_comment_route_is_404_when_the_comments_tool_is_hidden_even_for_the_comments_own_author(): void
    {
        $author = User::factory()->create();
        $tool = Tool::factory()->create();
        $comment = ToolComment::factory()->for($tool)->for($author, 'author')->create(['body' => 'Преди']);

        // The tool was edited by its creator and went back to review: the commenter can no longer see it.
        $tool->forceFill(['status' => ToolStatus::Pending])->save();

        $this->actingAs($author);
        $this->patchJson("/api/comments/{$comment->id}", ['body' => 'Опит'])->assertNotFound()->assertExactJson(self::NOT_FOUND);
        $this->deleteJson("/api/comments/{$comment->id}")->assertNotFound()->assertExactJson(self::NOT_FOUND);

        $this->assertSame('Преди', $comment->fresh()->body);
    }

    public function test_the_owner_reaches_comments_on_every_tool(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $hiddenTool = $this->toolWithStatus(ToolStatus::Pending);
        $comment = ToolComment::factory()->for($hiddenTool)->create();

        // Visible to the owner, so no 404: moderation works (a 422 for writes, see ToolCommentControllerTest).
        $this->actingAs($owner)->deleteJson("/api/comments/{$comment->id}")->assertNoContent();
    }

    public function test_the_author_of_a_pending_tool_reaches_its_comments_but_not_other_tools(): void
    {
        $author = User::factory()->create();
        $own = $this->toolWithStatus(ToolStatus::Pending, $author);
        $someoneElses = $this->toolWithStatus(ToolStatus::Pending);
        $onOwn = ToolComment::factory()->for($own)->create();
        $onOthers = ToolComment::factory()->for($someoneElses)->create();

        $this->actingAs($author);

        $this->deleteJson("/api/comments/{$onOthers->id}")->assertNotFound();
        $this->assertTrue(ToolComment::whereKey($onOthers->id)->exists(), 'still there');
        // Their own pending tool's comment is visible to them, but only the comment's author or the owner may delete it.
        $this->deleteJson("/api/comments/{$onOwn->id}")->assertForbidden();
    }

    public function test_a_non_numeric_comment_id_is_a_404(): void
    {
        $this->actingAs(User::factory()->create());

        $this->patchJson('/api/comments/abc', ['body' => 'x'])->assertNotFound()->assertExactJson(self::NOT_FOUND);
        $this->deleteJson('/api/comments/1%20OR%201=1')->assertNotFound();
    }

    public function test_an_id_with_anything_after_the_digits_is_a_404_not_the_row_the_database_would_cast_it_to(): void
    {
        // MySQL compares `id = '1abc'` as the number 1 (SQLite does not): without the digits-only rule the URL
        // `/api/comments/{id}abc` reached the comment. Run on MySQL in the scratch-database pass (security review L7).
        $user = User::factory()->create();
        $tool = Tool::factory()->create();
        $comment = ToolComment::factory()->for($tool)->for($user, 'author')->create(['body' => 'Остава']);

        $this->actingAs($user);

        foreach (["{$comment->id}abc", "{$comment->id}%20OR%201=1", "{$comment->id}.0", "0{$comment->id}x"] as $id) {
            $this->patchJson("/api/comments/{$id}", ['body' => 'Хак'])->assertNotFound()->assertExactJson(self::NOT_FOUND);
            $this->deleteJson("/api/comments/{$id}")->assertNotFound()->assertExactJson(self::NOT_FOUND);
        }
        foreach (["{$tool->id}abc", "{$tool->id}.5"] as $id) {
            $this->getJson("/api/tools/{$id}")->assertNotFound()->assertExactJson(self::NOT_FOUND);
            $this->putJson("/api/tools/{$id}/rating", ['rating' => 3])->assertNotFound();
            $this->getJson("/api/tools/{$id}/comments")->assertNotFound();
        }

        $this->assertSame('Остава', $comment->fresh()->body);
        $this->assertSame(0, ToolRating::count());
        // The real ids still work.
        $this->getJson("/api/tools/{$tool->id}")->assertOk();
    }

    public function test_a_comment_cannot_be_reached_through_another_tools_url(): void
    {
        // There is no `/tools/{tool}/comments/{comment}` route, so a comment id never gets paired with a
        // tool id from the client: the comment's own tool decides.
        $tool = Tool::factory()->create();
        $comment = ToolComment::factory()->for($tool)->create();

        $this->actingAs(User::factory()->create())
            ->deleteJson("/api/tools/{$tool->id}/comments/{$comment->id}")
            ->assertNotFound();
        $this->assertSame(1, ToolComment::count());
    }

    public function test_both_bindings_are_registered_by_the_service_provider_not_by_the_routes_file(): void
    {
        // A cached route file (`route:cache`) is not loaded again, so a `Route::bind()` written in routes/api.php
        // would silently vanish and `{comment}` would fall back to an unscoped lookup. The provider always runs.
        $this->assertNotNull(Route::getBindingCallback('tool'));
        $this->assertNotNull(Route::getBindingCallback('comment'));
        $this->assertStringNotContainsString('Route::bind', (string) file_get_contents(base_path('routes/api.php')));
        $this->assertStringNotContainsString('Route::model', (string) file_get_contents(base_path('routes/api.php')));
    }

    /**
     * @return non-empty-string
     */
    private function fill(string $uri, int $toolId, int $commentId): string
    {
        return str_replace(['{tool}', '{comment}'], [(string) $toolId, (string) $commentId], $uri);
    }
}
