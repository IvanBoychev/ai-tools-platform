<?php

namespace Tests\Feature\Http;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

/**
 * Day 5 Stage 2b, item 7: a unique-index violation that validation could not see (another request
 * won the race between the `unique` check and the insert, or a stored row the check does not match)
 * is a 422 with a field error, not a 500.
 *
 * The race is simulated with a model event that inserts the conflicting row right before the real
 * insert or update, i.e. after validation passed. On SQLite the message names the columns, on MySQL
 * the index; CI runs these on MySQL, so both ways of reading the violation are exercised.
 */
class UniqueViolationTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    private const TAKEN = 'Вече има запис с такова „Име“.';

    /**
     * Run `$conflict` once, right before the next `$model` event of this name.
     *
     * @param  class-string<Model>  $model
     */
    private function raceBefore(string $model, string $event, callable $conflict): void
    {
        $done = false;

        $model::{$event}(function () use (&$done, $model, $conflict): void {
            if ($done) {
                return;
            }

            $done = true;
            $model::withoutEvents($conflict);
        });
    }

    public function test_a_category_name_taken_in_the_meantime_is_422_on_name(): void
    {
        $this->raceBefore(Category::class, 'creating', fn () => Category::factory()->create(['name' => 'Race Category', 'slug' => 'race-category']));

        $this->actingAs(User::factory()->withRole(Role::Qa)->create())
            ->postJson('/api/categories', ['name' => 'Race Category'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => self::TAKEN]);

        $this->assertSame(1, Category::where('name', 'Race Category')->count());
    }

    public function test_a_tool_name_taken_in_the_meantime_is_422_on_name_and_nothing_is_left_behind(): void
    {
        $user = User::factory()->withRole(Role::Frontend)->create();
        $this->raceBefore(Tool::class, 'creating', fn () => Tool::factory()->create(['name' => 'Race Tool']));

        $this->postTool($user, $this->validToolPayload([
            'name' => 'Race Tool',
            // `create()`, not `image()`: the container has no GD (same as the image tests).
            'images' => [UploadedFile::fake()->create('shot.png', 10, 'image/png')],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => self::TAKEN]);

        // The failed create left no tool of this user, no audit row and no uploaded file.
        $this->assertSame(0, Tool::where('user_id', $user->id)->count());
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_renaming_a_tool_to_a_name_taken_in_the_meantime_is_422_on_name(): void
    {
        $user = User::factory()->withRole(Role::Backend)->create();
        $tool = Tool::factory()->for($user, 'creator')->create(['name' => 'Old Name']);
        $this->raceBefore(Tool::class, 'updating', fn () => Tool::factory()->create(['name' => 'New Name']));

        $this->putTool($user, $tool, $this->validToolPayload(['name' => 'New Name']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => self::TAKEN]);

        $this->assertSame('Old Name', $tool->fresh()->name);
    }

    public function test_a_tag_stored_under_another_slug_is_reused_not_refused(): void
    {
        // Same name, different slug: looking up by slug alone finds nothing and the insert would hit the
        // unique name. The stored tag is reused instead; an answer would also confirm that a tag exists
        // even when it only sits on hidden tools (security review of Stage 2b, L1).
        $stored = Tag::factory()->create(['name' => 'Dup', 'slug' => 'something-else']);
        $user = User::factory()->withRole(Role::Pm)->create();

        $this->postTool($user, $this->validToolPayload(['tags' => ['Dup']]))->assertCreated()
            ->assertJsonPath('tags.0.id', $stored->id);

        $this->assertSame(1, Tag::count());
    }

    public function test_a_tag_name_taken_in_the_meantime_under_another_slug_is_422_on_tags(): void
    {
        // The backstop for the race the lookup above cannot see (the conflicting tag appears after it).
        $user = User::factory()->withRole(Role::Pm)->create();
        $this->raceBefore(Tag::class, 'creating', fn () => Tag::factory()->create(['name' => 'Racy', 'slug' => 'other-slug']));

        $this->postTool($user, $this->validToolPayload(['tags' => ['Racy']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags' => 'Вече има таг с такова име.']);

        $this->assertSame(0, Tool::where('user_id', $user->id)->count());
    }

    public function test_a_violation_of_an_index_we_do_not_know_stays_a_500(): void
    {
        // A violation nobody mapped is a bug to see, not something to dress up as a field error.
        Route::post('/_unmapped-unique-violation', function (): void {
            $tool = Tool::factory()->create();
            DB::table('tool_roles')->insert(['tool_id' => $tool->id, 'role' => 'qa']);
            DB::table('tool_roles')->insert(['tool_id' => $tool->id, 'role' => 'qa']);
        });

        $this->postJson('/_unmapped-unique-violation')->assertStatus(500);
    }
}
