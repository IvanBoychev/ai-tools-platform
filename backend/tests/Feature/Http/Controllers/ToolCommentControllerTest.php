<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\AuditLog;
use App\Models\Tool;
use App\Models\ToolComment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * The comment endpoints (Day 5, D4): list, create, edit, delete, who may do what, the audit row of a
 * moderation delete and the throttles.
 */
class ToolCommentControllerTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    private const NOT_APPROVED = 'Инструментът още не е одобрен.';

    private const FORBIDDEN = 'Нямаш права за това действие.';

    // --- list ---------------------------------------------------------------------------------------------

    #[DataProvider('allRoles')]
    public function test_every_role_can_list_and_add_comments_on_an_approved_tool(Role $role): void
    {
        $tool = Tool::factory()->create();
        $user = User::factory()->withRole($role)->create();

        $this->actingAs($user);
        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Полезен инструмент.'])->assertCreated();

        $this->getJson("/api/tools/{$tool->id}/comments")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Полезен инструмент.');
    }

    public function test_the_tool_author_can_comment_on_their_own_tool(): void
    {
        $author = User::factory()->create();
        $tool = $this->toolWithStatus(ToolStatus::Approved, $author);

        $this->actingAs($author)->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Отговарям на въпроса.'])
            ->assertCreated()
            ->assertJsonPath('author.id', $author->id);
    }

    public function test_an_empty_list_is_an_empty_page(): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}/comments")
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_comments_are_newest_first_and_only_those_of_the_tool(): void
    {
        $tool = Tool::factory()->create();
        $old = ToolComment::factory()->for($tool)->create(['created_at' => now()->subDays(2)]);
        $new = ToolComment::factory()->for($tool)->create(['created_at' => now()->subMinute()]);
        $mid = ToolComment::factory()->for($tool)->create(['created_at' => now()->subDay()]);
        ToolComment::factory()->create(); // another tool

        $ids = $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}/comments")->json('data.*.id');

        $this->assertSame([$new->id, $mid->id, $old->id], $ids);
    }

    public function test_comments_made_at_the_same_second_keep_a_stable_order_newest_id_first(): void
    {
        $tool = Tool::factory()->create();
        $at = now()->subHour();
        $first = ToolComment::factory()->for($tool)->create(['created_at' => $at]);
        $second = ToolComment::factory()->for($tool)->create(['created_at' => $at]);

        $ids = $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}/comments")->json('data.*.id');

        $this->assertSame([$second->id, $first->id], $ids);
    }

    public function test_the_list_has_20_per_page(): void
    {
        $tool = Tool::factory()->create();
        foreach (range(1, 25) as $minutes) {
            ToolComment::factory()->for($tool)->create(['created_at' => now()->subMinutes($minutes)]);
        }

        $this->actingAs(User::factory()->create());

        $first = $this->getJson("/api/tools/{$tool->id}/comments")->assertOk();
        $second = $this->getJson("/api/tools/{$tool->id}/comments?page=2")->assertOk();

        $this->assertCount(20, $first->json('data'));
        $this->assertCount(5, $second->json('data'));
        $this->assertSame(25, $first->json('meta.total'));
        $this->assertSame(array_unique([...$first->json('data.*.id'), ...$second->json('data.*.id')]), [...$first->json('data.*.id'), ...$second->json('data.*.id')]);
    }

    public function test_an_invalid_page_is_422(): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}/comments?page=0")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');
    }

    public function test_an_item_has_exactly_the_documented_shape(): void
    {
        $tool = Tool::factory()->create();
        $author = User::factory()->create(['name' => 'Елена Петрова']);
        ToolComment::factory()->for($tool)->for($author, 'author')->create(['body' => "Ред едно\nРед две"]);

        $item = $this->actingAs($author)->getJson("/api/tools/{$tool->id}/comments")->json('data.0');

        $this->assertSame(['id', 'body', 'author', 'created_at', 'updated_at', 'edited', 'can'], array_keys($item));
        $this->assertSame(['id' => $author->id, 'name' => 'Елена Петрова'], $item['author']);
        $this->assertSame(['update' => true, 'delete' => true], $item['can']);
        $this->assertFalse($item['edited']);
        $this->assertSame("Ред едно\nРед две", $item['body'], 'line breaks are kept');
    }

    public function test_the_author_is_null_for_a_comment_whose_user_was_removed(): void
    {
        $tool = Tool::factory()->create();
        $comment = ToolComment::factory()->for($tool)->withoutAuthor()->create();

        $item = $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}/comments")->json('data.0');

        $this->assertSame($comment->id, $item['id']);
        $this->assertNull($item['author']);
        $this->assertSame(['update' => false, 'delete' => false], $item['can']);
    }

    public function test_can_flags_follow_the_viewer(): void
    {
        $tool = Tool::factory()->create();
        $author = User::factory()->create();
        $owner = User::factory()->withRole(Role::Owner)->create();
        ToolComment::factory()->for($tool)->for($author, 'author')->create();

        $flags = fn (User $viewer): array => $this->actingAs($viewer)->getJson("/api/tools/{$tool->id}/comments")->json('data.0.can');

        $this->assertSame(['update' => true, 'delete' => true], $flags($author));
        $this->assertSame(['update' => false, 'delete' => false], $flags(User::factory()->create()));
        $this->assertSame(['update' => false, 'delete' => true], $flags($owner), 'the owner moderates, but cannot rewrite');
    }

    public function test_the_list_does_not_run_a_query_per_comment(): void
    {
        $tool = Tool::factory()->create();
        $viewer = User::factory()->create();
        ToolComment::factory()->count(2)->for($tool)->create();
        $this->actingAs($viewer)->getJson("/api/tools/{$tool->id}/comments")->assertOk(); // warm-up (cached 2FA policy)

        $count = function () use ($tool): int {
            $queries = 0;
            DB::listen(function () use (&$queries): void {
                $queries++;
            });
            $this->getJson("/api/tools/{$tool->id}/comments")->assertOk();

            return $queries;
        };

        $few = $count();
        ToolComment::factory()->count(18)->for($tool)->create();
        $many = $count();

        $this->assertSame($few, $many);
    }

    // --- create -------------------------------------------------------------------------------------------

    public function test_a_new_comment_is_201_with_the_author_and_the_default_flags(): void
    {
        $tool = Tool::factory()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Работи чудесно.'])->assertCreated();

        $this->assertSame('Работи чудесно.', $response->json('body'));
        $this->assertSame(['id' => $user->id, 'name' => $user->name], $response->json('author'));
        $this->assertFalse($response->json('edited'));
        $this->assertSame(['update' => true, 'delete' => true], $response->json('can'));
        $this->assertDatabaseHas('tool_comments', ['tool_id' => $tool->id, 'user_id' => $user->id, 'edited_at' => null]);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidBodies(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'spaces only' => ['    '],
            'a line break and tabs only' => ["\n\t \n"],
            '1001 characters' => [str_repeat('а', 1001)],
            'an array' => [['a']],
            'a number' => [123],
            'true' => [true],
        ];
    }

    #[DataProvider('invalidBodies')]
    public function test_an_invalid_body_is_422_on_the_body_field_for_create_and_edit(mixed $body): void
    {
        $tool = Tool::factory()->create();
        $user = User::factory()->create();
        $comment = ToolComment::factory()->for($tool)->for($user, 'author')->create(['body' => 'Преди']);

        $this->actingAs($user);

        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => $body])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->patchJson("/api/comments/{$comment->id}", ['body' => $body])
            ->assertUnprocessable()->assertJsonValidationErrors('body');

        $this->assertSame(1, ToolComment::count());
        $this->assertSame('Преди', $comment->fresh()->body);
    }

    public function test_exactly_1000_characters_are_accepted_counted_as_characters_not_bytes(): void
    {
        $tool = Tool::factory()->create();
        $body = str_repeat('я', 1000); // 2000 bytes in UTF-8

        $this->actingAs(User::factory()->create())->postJson("/api/tools/{$tool->id}/comments", ['body' => $body])
            ->assertCreated()
            ->assertJsonPath('body', $body);
        $this->assertSame($body, ToolComment::sole()->body);
    }

    public function test_one_character_is_enough(): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create())->postJson("/api/tools/{$tool->id}/comments", ['body' => '👍'])->assertCreated();
    }

    public function test_the_ends_are_trimmed_and_line_breaks_inside_are_kept(): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create())->postJson("/api/tools/{$tool->id}/comments", ['body' => "  \n Първи ред\n\nВтори ред \n "])
            ->assertCreated()
            ->assertJsonPath('body', "Първи ред\n\nВтори ред");
    }

    public function test_the_validation_message_is_in_bulgarian(): void
    {
        $tool = Tool::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => ' '])
            ->assertJsonPath('errors.body.0', 'Полето „Коментар“ е задължително.');
        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => str_repeat('a', 1001)])
            ->assertJsonPath('errors.body.0', 'Полето „Коментар“ не може да е по-дълго от 1000 символа.');
    }

    // --- edit ---------------------------------------------------------------------------------------------

    public function test_the_author_can_edit_and_the_comment_becomes_edited(): void
    {
        $author = User::factory()->create();
        $comment = ToolComment::factory()->for($author, 'author')->create(['body' => 'Преди']);

        $this->actingAs($author)->patchJson("/api/comments/{$comment->id}", ['body' => 'След'])
            ->assertOk()
            ->assertJsonPath('body', 'След')
            ->assertJsonPath('edited', true);

        $this->assertNotNull($comment->fresh()->edited_at);
    }

    public function test_saving_the_same_text_does_not_mark_the_comment_edited_or_write_anything(): void
    {
        $author = User::factory()->create();
        $comment = ToolComment::factory()->for($author, 'author')->create(['body' => 'Същото']);
        $updatedAt = $comment->fresh()->updated_at;
        $this->travel(1)->hour();

        // Padding is trimmed, so this is the same text too.
        $this->actingAs($author)->patchJson("/api/comments/{$comment->id}", ['body' => '  Същото  '])
            ->assertOk()
            ->assertJsonPath('edited', false);

        $fresh = $comment->fresh();
        $this->assertNull($fresh->edited_at);
        $this->assertTrue($fresh->updated_at->equalTo($updatedAt), 'no write at all');
    }

    public function test_editing_does_not_change_the_author_the_tool_or_the_creation_date(): void
    {
        $author = User::factory()->create();
        $comment = ToolComment::factory()->for($author, 'author')->create(['created_at' => now()->subDay()]);
        $created = $comment->fresh()->created_at;

        $this->actingAs($author)->patchJson("/api/comments/{$comment->id}", ['body' => 'Нов текст'])->assertOk();

        $fresh = $comment->fresh();
        $this->assertSame($author->id, $fresh->user_id);
        $this->assertSame($comment->tool_id, $fresh->tool_id);
        $this->assertTrue($fresh->created_at->equalTo($created));
    }

    public function test_nobody_but_the_author_can_edit_not_even_the_owner(): void
    {
        $comment = ToolComment::factory()->create(['body' => 'Моето']);

        foreach ([User::factory()->create(), User::factory()->withRole(Role::Owner)->create()] as $other) {
            $this->actingAs($other)->patchJson("/api/comments/{$comment->id}", ['body' => 'Чуждо'])
                ->assertForbidden()
                ->assertExactJson(['message' => self::FORBIDDEN]);
        }

        $this->assertSame('Моето', $comment->fresh()->body);
    }

    public function test_a_comment_whose_author_was_removed_cannot_be_edited_by_anyone(): void
    {
        $comment = ToolComment::factory()->withoutAuthor()->create();

        foreach ([User::factory()->create(), User::factory()->withRole(Role::Owner)->create()] as $user) {
            $this->actingAs($user)->patchJson("/api/comments/{$comment->id}", ['body' => 'Нещо'])->assertForbidden();
        }
    }

    // --- delete -------------------------------------------------------------------------------------------

    public function test_the_author_can_delete_their_comment_without_an_audit_row(): void
    {
        $author = User::factory()->create();
        $comment = ToolComment::factory()->for($author, 'author')->create();

        $this->actingAs($author)->deleteJson("/api/comments/{$comment->id}")->assertNoContent();

        $this->assertSame(0, ToolComment::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_someone_else_cannot_delete_it(): void
    {
        $comment = ToolComment::factory()->create();

        $this->actingAs(User::factory()->create())->deleteJson("/api/comments/{$comment->id}")
            ->assertForbidden()
            ->assertExactJson(['message' => self::FORBIDDEN]);

        $this->assertSame(1, ToolComment::count());
    }

    public function test_the_owner_can_delete_any_comment_and_it_is_audited_without_the_text(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = Tool::factory()->create(['name' => 'Рядък инструмент']);
        $author = User::factory()->create();
        $comment = ToolComment::factory()->for($tool)->for($author, 'author')->create(['body' => 'Тайна дума: хризантема']);

        $this->actingAs($owner)->withHeader('User-Agent', 'ModerationProbe/1.0')
            ->deleteJson("/api/comments/{$comment->id}")
            ->assertNoContent();

        $this->assertSame(0, ToolComment::count());

        $row = AuditLog::sole();
        $this->assertSame(AuditAction::CommentDeletedByOwner, $row->action);
        $this->assertSame('comment.deleted_by_owner', $row->action->value);
        $this->assertSame($owner->id, $row->user_id);
        $this->assertSame(Tool::class, $row->subject_type);
        $this->assertSame($tool->id, $row->subject_id);
        $this->assertSame('Рядък инструмент', $row->subject_label);
        // assertEquals: MySQL's JSON column reorders object keys.
        $this->assertEquals(['comment_id' => $comment->id, 'author_id' => $author->id], $row->metadata);
        $this->assertSame('ModerationProbe/1.0', $row->user_agent);

        $everything = json_encode($row->getAttributes(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('хризантема', $everything, 'the comment text is never logged');
    }

    public function test_the_owner_deleting_their_own_comment_is_not_moderation_and_not_audited(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $comment = ToolComment::factory()->for($owner, 'author')->create();

        $this->actingAs($owner)->deleteJson("/api/comments/{$comment->id}")->assertNoContent();

        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_owner_can_remove_a_comment_whose_author_was_removed_and_the_row_says_so(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $comment = ToolComment::factory()->withoutAuthor()->create();

        $this->actingAs($owner)->deleteJson("/api/comments/{$comment->id}")->assertNoContent();

        $this->assertEquals(['comment_id' => $comment->id, 'author_id' => null], AuditLog::sole()->metadata);
    }

    public function test_the_audit_row_and_the_delete_stand_or_fall_together(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $comment = ToolComment::factory()->create();
        ToolComment::deleting(function (): never {
            throw new RuntimeException('the delete fails after the audit row was written');
        });

        $this->actingAs($owner)->deleteJson("/api/comments/{$comment->id}")->assertServerError();

        $this->assertSame(1, ToolComment::count());
        $this->assertSame(0, AuditLog::count(), 'no log row for a delete that did not happen');
    }

    public function test_deleting_twice_is_404_the_second_time(): void
    {
        $author = User::factory()->create();
        $comment = ToolComment::factory()->for($author, 'author')->create();

        $this->actingAs($author)->deleteJson("/api/comments/{$comment->id}")->assertNoContent();
        $this->deleteJson("/api/comments/{$comment->id}")->assertNotFound();
    }

    public function test_deleting_the_tool_deletes_its_comments_through_the_api_too(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = Tool::factory()->create();
        ToolComment::factory()->count(3)->for($tool)->create();

        $this->actingAs($owner)->deleteJson("/api/tools/{$tool->id}")->assertNoContent();

        $this->assertSame(0, ToolComment::count());
    }

    // --- tools that are not approved -----------------------------------------------------------------------

    #[DataProvider('notApprovedStatuses')]
    public function test_the_author_of_a_tool_that_is_not_approved_gets_422_to_list_and_to_write(ToolStatus $status): void
    {
        $author = User::factory()->create();
        $tool = $this->toolWithStatus($status, $author);
        $own = ToolComment::factory()->for($tool)->for($author, 'author')->create();

        $this->actingAs($author);

        $expected = ['message' => self::NOT_APPROVED, 'errors' => ['tool' => [self::NOT_APPROVED]]];
        $this->getJson("/api/tools/{$tool->id}/comments")->assertUnprocessable()->assertExactJson($expected);
        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Ей'])->assertUnprocessable()->assertExactJson($expected);
        $this->patchJson("/api/comments/{$own->id}", ['body' => 'Ей'])->assertUnprocessable()->assertExactJson($expected);
        $this->assertSame(1, ToolComment::count());
    }

    /**
     * @return array<string, array{ToolStatus}>
     */
    public static function notApprovedStatuses(): array
    {
        return ['pending' => [ToolStatus::Pending], 'rejected' => [ToolStatus::Rejected]];
    }

    public function test_the_owner_gets_422_on_a_tool_that_is_not_approved_but_can_still_delete(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $tool = Tool::factory()->create();
        $comment = ToolComment::factory()->for($tool)->create();
        $tool->forceFill(['status' => ToolStatus::Pending])->save(); // an edit sent it back to review

        $this->actingAs($owner);

        $this->getJson("/api/tools/{$tool->id}/comments")->assertUnprocessable();
        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Ей'])->assertUnprocessable();
        // Moderation is never blocked.
        $this->deleteJson("/api/comments/{$comment->id}")->assertNoContent();
        $this->assertSame(1, AuditLog::count());
    }

    public function test_comments_are_kept_while_the_tool_waits_and_come_back_when_it_is_approved(): void
    {
        $tool = Tool::factory()->create();
        ToolComment::factory()->count(2)->for($tool)->create();
        $reader = User::factory()->create();

        $tool->forceFill(['status' => ToolStatus::Pending])->save();
        $this->actingAs($reader)->getJson("/api/tools/{$tool->id}/comments")->assertNotFound();
        $this->assertSame(2, ToolComment::count());

        $tool->forceFill(['status' => ToolStatus::Approved])->save();
        $this->getJson("/api/tools/{$tool->id}/comments")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_comment_does_not_touch_the_tool(): void
    {
        $tool = Tool::factory()->create();
        $before = $tool->fresh()->updated_at;
        $this->travel(2)->hours();
        $author = User::factory()->create();

        $this->actingAs($author);
        $id = $this->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Едно'])->json('id');
        $this->patchJson("/api/comments/{$id}", ['body' => 'Две'])->assertOk();
        $this->deleteJson("/api/comments/{$id}")->assertNoContent();

        // `updated_at` is the version the owner's approve/reject is checked against (409).
        $this->assertTrue($tool->fresh()->updated_at->equalTo($before));
    }

    // --- throttles ------------------------------------------------------------------------------------------

    public function test_creating_comments_is_limited_to_10_a_minute_per_user_with_a_bulgarian_429(): void
    {
        $tool = Tool::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user);
        foreach (range(1, 10) as $n) {
            $this->postJson("/api/tools/{$tool->id}/comments", ['body' => "Коментар {$n}"])->assertCreated();
        }

        $response = $this->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Единадесети'])->assertStatus(429);

        $this->assertMatchesRegularExpression('/^Твърде много опити\. Опитайте отново след \d+ сек\.$/u', $response->json('message'));
        $this->assertNotNull($response->headers->get('Retry-After'));
        $this->assertSame(10, ToolComment::count());

        // Another user is not affected, and the limit does not block reading.
        $this->actingAs(User::factory()->create())->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Аз съм друг'])->assertCreated();
        $this->actingAs($user)->getJson("/api/tools/{$tool->id}/comments")->assertOk();
    }

    public function test_a_rejected_create_counts_toward_the_limit_too(): void
    {
        $tool = Tool::factory()->create();

        $this->actingAs(User::factory()->create());
        foreach (range(1, 10) as $_) {
            $this->postJson("/api/tools/{$tool->id}/comments", ['body' => ''])->assertUnprocessable();
        }

        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Валиден'])->assertStatus(429);
    }

    public function test_editing_comments_has_its_own_limit_of_30_a_minute_per_user_with_a_bulgarian_429(): void
    {
        $author = User::factory()->create();
        $comment = ToolComment::factory()->for($author, 'author')->create();

        $this->actingAs($author);
        foreach (range(1, 30) as $n) {
            $this->patchJson("/api/comments/{$comment->id}", ['body' => "Версия {$n}"])->assertOk();
        }

        $response = $this->patchJson("/api/comments/{$comment->id}", ['body' => 'Тридесет и първа'])->assertStatus(429);

        $this->assertMatchesRegularExpression('/^Твърде много опити\. Опитайте отново след \d+ сек\.$/u', $response->json('message'));
        $this->assertNotNull($response->headers->get('Retry-After'));
        $this->assertSame('Версия 30', $comment->fresh()->body);

        // Another user is not affected.
        $other = ToolComment::factory()->create();
        $this->actingAs($other->author)->patchJson("/api/comments/{$other->id}", ['body' => 'Мое'])->assertOk();
    }

    public function test_the_create_and_the_edit_limits_do_not_share_a_bucket(): void
    {
        $tool = Tool::factory()->create();
        $author = User::factory()->create();
        $comment = ToolComment::factory()->for($tool)->for($author, 'author')->create();

        $this->actingAs($author);
        foreach (range(1, 10) as $n) {
            $this->postJson("/api/tools/{$tool->id}/comments", ['body' => "Нов {$n}"])->assertCreated();
        }
        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Още един'])->assertStatus(429);

        // Creating is used up, editing and deleting still work.
        $this->patchJson("/api/comments/{$comment->id}", ['body' => 'Поправка'])->assertOk();
        $this->deleteJson("/api/comments/{$comment->id}")->assertNoContent();
    }

    public function test_deleting_is_not_throttled_like_creating(): void
    {
        $author = User::factory()->create();
        $comments = ToolComment::factory()->count(12)->for($author, 'author')->create();

        $this->actingAs($author);
        foreach ($comments as $comment) {
            $this->deleteJson("/api/comments/{$comment->id}")->assertNoContent();
        }

        $this->assertSame(0, ToolComment::count());
    }

    public function test_a_guest_gets_401_everywhere(): void
    {
        $tool = Tool::factory()->create();
        $comment = ToolComment::factory()->for($tool)->create();

        $this->getJson("/api/tools/{$tool->id}/comments")->assertUnauthorized();
        $this->postJson("/api/tools/{$tool->id}/comments", ['body' => 'Ей'])->assertUnauthorized();
        $this->patchJson("/api/comments/{$comment->id}", ['body' => 'Ей'])->assertUnauthorized();
        $this->deleteJson("/api/comments/{$comment->id}")->assertUnauthorized();
    }
}
