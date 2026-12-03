<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Category;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

class CategoryControllerTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    public function test_index_lists_categories_by_name_with_their_tool_counts(): void
    {
        $beta = Category::factory()->create(['name' => 'Beta', 'slug' => 'beta']);
        $alpha = Category::factory()->create(['name' => 'Alpha', 'slug' => 'alpha']);
        $gamma = Category::factory()->create(['name' => 'Gamma', 'slug' => 'gamma']);
        $beta->tools()->attach(Tool::factory()->count(2)->create());
        $gamma->tools()->attach(Tool::factory()->create());

        $response = $this->actingAs(User::factory()->create())->getJson('/api/categories');

        $response->assertOk();
        $response->assertExactJson([
            ['id' => $alpha->id, 'name' => 'Alpha', 'slug' => 'alpha', 'tools_count' => 0],
            ['id' => $beta->id, 'name' => 'Beta', 'slug' => 'beta', 'tools_count' => 2],
            ['id' => $gamma->id, 'name' => 'Gamma', 'slug' => 'gamma', 'tools_count' => 1],
        ]);
    }

    public function test_any_logged_in_user_can_create_a_category(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/categories', ['name' => 'Code Helpers']);

        $response->assertCreated();
        $response->assertJsonPath('name', 'Code Helpers');
        $response->assertJsonPath('slug', 'code-helpers');
        $response->assertJsonPath('tools_count', 0);
        $this->assertDatabaseHas('categories', ['name' => 'Code Helpers', 'slug' => 'code-helpers']);
    }

    public function test_a_cyrillic_name_gets_a_transliterated_ascii_slug(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/categories', ['name' => 'Нова категория']);

        $response->assertCreated();
        $slug = $response->json('slug');
        $this->assertSame(Str::slug('Нова категория'), $slug);
        $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function duplicateNames(): array
    {
        return [
            'same name' => ['Testing', 'Testing'],
            'same name, different letter case' => ['Testing', 'testing'],
            'surrounding spaces' => ['Testing', '  TESTING  '],
        ];
    }

    #[DataProvider('duplicateNames')]
    public function test_a_duplicate_name_is_rejected(string $existing, string $submitted): void
    {
        Category::factory()->create(['name' => $existing, 'slug' => Str::slug($existing)]);

        $response = $this->actingAs(User::factory()->create())->postJson('/api/categories', ['name' => $submitted]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name' => 'Вече има запис с такова „Име“.']);
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_a_different_name_with_the_same_slug_is_rejected_as_a_duplicate(): void
    {
        Category::factory()->create(['name' => 'code-review', 'slug' => 'code-review']);

        $response = $this->actingAs(User::factory()->create())->postJson('/api/categories', ['name' => 'Code Review']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name' => 'Вече има запис с такова „Име“.']);
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_a_cyrillic_name_that_differs_only_in_letter_case_is_rejected(): void
    {
        Category::factory()->create(['name' => 'Тестване', 'slug' => Str::slug('Тестване')]);

        $response = $this->actingAs(User::factory()->create())->postJson('/api/categories', ['name' => 'тестване']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('categories', 1);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidNames(): array
    {
        return [
            'missing' => [null],
            'too long' => [str_repeat('a', 61)],
            'not text' => [['x']],
            'no letters or digits' => ['!!!'],
            'slug longer than the column' => [str_repeat('щ', 40)], // 40 letters become 120 ASCII characters
        ];
    }

    #[DataProvider('invalidNames')]
    public function test_an_invalid_name_is_rejected(mixed $name): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/categories', ['name' => $name]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('categories', 0);
    }

    public function test_the_missing_name_message_is_in_bulgarian(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/categories', []);

        $response->assertJsonValidationErrors(['name' => 'Полето „Име“ е задължително.']);
    }
}
