<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\Category;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CategorySeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function seededCategories(): array
    {
        return [
            'code assistants' => ['Асистенти за код', 'asistenti-za-kod'],
            'chat and writing' => ['Чат и писане', 'cat-i-pisane'],
            'design and images' => ['Дизайн и изображения', 'dizain-i-izobrazeniia'],
            'testing and qa' => ['Тестване и QA', 'testvane-i-qa'],
            'product and docs' => ['Продукт и документация', 'produkt-i-dokumentaciia'],
            'data and analytics' => ['Данни и анализи', 'danni-i-analizi'],
        ];
    }

    #[DataProvider('seededCategories')]
    public function test_creates_the_category_with_its_slug(string $name, string $slug): void
    {
        $this->seed(CategorySeeder::class);

        $this->assertDatabaseHas('categories', ['name' => $name, 'slug' => $slug]);
    }

    public function test_running_twice_still_leaves_exactly_six_categories(): void
    {
        $this->seed(CategorySeeder::class);

        $this->seed(CategorySeeder::class);

        $this->assertDatabaseCount('categories', 6);
    }

    public function test_rerunning_restores_a_changed_name_and_keeps_the_row(): void
    {
        $this->seed(CategorySeeder::class);
        $category = Category::where('slug', 'testvane-i-qa')->firstOrFail();
        $category->update(['name' => 'Changed name']);

        $this->seed(CategorySeeder::class);

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Тестване и QA']);
        $this->assertDatabaseCount('categories', 6);
    }

    public function test_refuses_to_run_in_production_and_creates_no_categories(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $seeder = $this->app->make(CategorySeeder::class);

        // Call run() directly: `db:seed` asks for confirmation in production and, when
        // non-interactive, returns without running the seeder, so it would never throw.
        $this->assertThrows(
            fn () => $seeder->run(),
            RuntimeException::class,
            'CategorySeeder creates demo data and must not run in production.',
        );

        // Back to the testing environment: LazilyRefreshDatabase refuses to migrate in production.
        $this->app->detectEnvironment(fn () => 'testing');
        $this->assertDatabaseCount('categories', 0);
    }
}
