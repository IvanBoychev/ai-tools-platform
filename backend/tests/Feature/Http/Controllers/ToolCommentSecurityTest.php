<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Tool;
use App\Models\ToolComment;
use App\Models\ToolRating;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Hostile input to the comment API (Day 5, Stage 4a). A comment is plain text: whatever is sent is stored and
 * returned byte for byte (the frontend renders it as text, never as HTML or Markdown), and nothing in the
 * body can choose who wrote it or where it goes.
 */
class ToolCommentSecurityTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function hostileBodies(): array
    {
        return [
            'SQL: drop table' => ["'; DROP TABLE tools; --"],
            'SQL: always true' => ['1 OR 1=1'],
            'SQL: union' => ["' UNION SELECT email, password FROM users --"],
            'SQL: quote and comment' => ['" OR ""="'],
            'SQL: backslash' => ['\\\' OR 1=1; -- \\'],
            'HTML: script tag' => ['<script>alert(1)</script>'],
            'HTML: image onerror' => ['<img src=x onerror=alert(1)>'],
            'HTML: link' => ['<a href="javascript:alert(1)">клик</a>'],
            'HTML: entities' => ['&lt;b&gt;не е удебелено&lt;/b&gt; &amp; &#60;'],
            'Markdown: image and link' => ['![x](https://tracker.example/p.png) [a](javascript:alert(1))'],
            'template syntax' => ['{{ 7*7 }} ${7*7} <?php echo 1; ?> {!! $x !!}'],
            // Invisible characters sit in the MIDDLE: Laravel's TrimStrings strips zero-width ones at the ends.
            'unicode, an emoji and invisible characters' => ["Здравей 👋 — „кавички“ \u{202E} \u{200B} край"],
            'null-like text' => ['null'],
        ];
    }

    #[DataProvider('hostileBodies')]
    public function test_a_hostile_body_is_stored_and_returned_byte_for_byte_and_the_tables_survive(string $body): void
    {
        $tool = Tool::factory()->create();
        $user = User::factory()->create();
        $tools = Tool::count();

        $this->actingAs($user);

        // Create: the answer and the row.
        $created = $this->postJson("/api/tools/{$tool->id}/comments", ['body' => $body])->assertCreated();
        $this->assertSame($body, $created->json('body'));
        $id = $created->json('id');
        $this->assertSame($body, ToolComment::findOrFail($id)->getRawOriginal('body'));

        // The list.
        $this->assertSame($body, $this->getJson("/api/tools/{$tool->id}/comments")->json('data.0.body'));

        // Edit with the same kind of text: it is a different body, so it is stored as sent too.
        $edited = $this->patchJson("/api/comments/{$id}", ['body' => $body.' ·'])->assertOk();
        $this->assertSame($body.' ·', $edited->json('body'));
        $this->assertSame($body.' ·', ToolComment::findOrFail($id)->getRawOriginal('body'));

        // Nothing was executed or damaged.
        foreach (['tools', 'tool_comments', 'tool_ratings', 'users', 'audit_logs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} is gone");
        }
        $this->assertSame($tools, Tool::count());
        $this->assertSame(1, ToolComment::count());
        $this->assertTrue(User::whereKey($user->id)->exists());
    }

    public function test_hostile_text_in_a_search_like_list_parameter_is_just_a_validation_error(): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create())
            ->getJson("/api/tools/{$tool->id}/comments?page=1%20OR%201=1")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');
        $this->assertTrue(Schema::hasTable('tools'));
    }

    public function test_a_hostile_rating_value_is_rejected_and_stores_nothing(): void
    {
        $tool = Tool::factory()->create();
        $this->actingAs(User::factory()->create());

        foreach (['5; DROP TABLE tool_ratings', '5 OR 1=1', '<script>', ['5'], '5'] as $value) {
            $this->putJson("/api/tools/{$tool->id}/rating", ['rating' => $value])->assertUnprocessable();
        }

        $this->assertSame(0, ToolRating::count());
        $this->assertTrue(Schema::hasTable('tool_ratings'));
    }

    public function test_extra_fields_are_ignored_on_create_and_the_author_is_always_the_caller(): void
    {
        $tool = Tool::factory()->create();
        $otherTool = Tool::factory()->create();
        $victim = User::factory()->create();
        $caller = User::factory()->create();

        $response = $this->actingAs($caller)->postJson("/api/tools/{$tool->id}/comments", [
            'body' => 'Само текстът се чете.',
            'user_id' => $victim->id,
            'tool_id' => $otherTool->id,
            'created_at' => '2020-01-01 00:00:00',
            'updated_at' => '2020-01-01 00:00:00',
            'edited_at' => '2020-01-01 00:00:00',
            'id' => 999,
            'edited' => true,
            'author' => ['id' => $victim->id, 'name' => 'Някой друг'],
            'can' => ['update' => false, 'delete' => false],
        ])->assertCreated();

        $row = ToolComment::sole();
        $this->assertSame($caller->id, $row->user_id, 'the author is the caller');
        $this->assertSame($tool->id, $row->tool_id, 'the tool is the one in the URL');
        $this->assertNotSame(999, $row->id);
        $this->assertTrue($row->created_at->isToday(), 'the server sets the dates');
        $this->assertTrue($row->updated_at->isToday());
        $this->assertNull($row->edited_at);

        $this->assertSame($caller->id, $response->json('author.id'));
        $this->assertSame($caller->name, $response->json('author.name'));
        $this->assertFalse($response->json('edited'));
        $this->assertSame(['update' => true, 'delete' => true], $response->json('can'));
        $this->assertSame(0, ToolComment::where('tool_id', $otherTool->id)->count());
    }

    public function test_extra_fields_are_ignored_on_edit_and_cannot_move_or_re_attribute_a_comment(): void
    {
        $author = User::factory()->create();
        $victim = User::factory()->create();
        $otherTool = Tool::factory()->create();
        $comment = ToolComment::factory()->for($author, 'author')->create(['body' => 'Преди', 'created_at' => now()->subDays(3)]);
        $created = $comment->fresh()->created_at;

        $this->actingAs($author)->patchJson("/api/comments/{$comment->id}", [
            'body' => 'Преди', // unchanged: the extras alone must not make it "edited"
            'user_id' => $victim->id,
            'tool_id' => $otherTool->id,
            'created_at' => '2030-01-01 00:00:00',
            'edited_at' => now()->toJSON(),
            'id' => 12345,
        ])->assertOk()->assertJsonPath('edited', false);

        $fresh = $comment->fresh();
        $this->assertSame($author->id, $fresh->user_id);
        $this->assertSame($comment->tool_id, $fresh->tool_id);
        $this->assertSame($comment->id, $fresh->id);
        $this->assertTrue($fresh->created_at->equalTo($created));
        $this->assertNull($fresh->edited_at);
    }

    public function test_extra_fields_cannot_push_a_rating_onto_another_user_or_tool(): void
    {
        // Covered in ToolRatingControllerTest too; here next to the comment twin so both write paths are pinned.
        $tool = Tool::factory()->create();
        $other = Tool::factory()->create();
        $victim = User::factory()->create();
        $caller = User::factory()->create();

        $this->actingAs($caller)->putJson("/api/tools/{$tool->id}/rating", [
            'rating' => 2, 'user_id' => $victim->id, 'tool_id' => $other->id,
        ])->assertOk();

        $this->assertSame(0, ToolRating::where('user_id', $victim->id)->count());
        $this->assertSame(0, ToolRating::where('tool_id', $other->id)->count());
        $this->assertSame($caller->id, ToolRating::sole()->user_id);
    }

    public function test_a_json_body_with_the_wrong_shape_is_a_clean_422_not_a_500(): void
    {
        $tool = Tool::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => ['$ne' => 1]])->assertUnprocessable();
        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => null])->assertUnprocessable();
        $this->postJson("/api/tools/{$tool->id}/comments", [])->assertUnprocessable();

        // Broken JSON: a client error, never a 500 (400 or 422 depending on how the framework reads the body).
        $broken = $this->call('POST', "/api/tools/{$tool->id}/comments", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{not json');
        $this->assertContains($broken->getStatusCode(), [400, 422]);
        $this->assertSame(0, ToolComment::count());
    }
}
