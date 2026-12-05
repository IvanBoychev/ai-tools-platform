<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Services\CacheInvalidator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class CategorySeeder extends Seeder
{
    public const CODE_ASSISTANTS = 'Асистенти за код';

    public const CHAT_AND_WRITING = 'Чат и писане';

    public const DESIGN_AND_IMAGES = 'Дизайн и изображения';

    public const TESTING_AND_QA = 'Тестване и QA';

    public const PRODUCT_AND_DOCS = 'Продукт и документация';

    public const DATA_AND_ANALYTICS = 'Данни и анализи';

    /**
     * Create (or update) the starter categories. Safe to run repeatedly.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('CategorySeeder creates demo data and must not run in production.');
        }

        foreach ($this->names() as $name) {
            // Matched by slug, so a renamed category is updated instead of duplicated.
            Category::updateOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
        }

        // Seeding writes straight to the database: drop the cached category list.
        app(CacheInvalidator::class)->forgetCategoryCaches();
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return [
            self::CODE_ASSISTANTS,
            self::CHAT_AND_WRITING,
            self::DESIGN_AND_IMAGES,
            self::TESTING_AND_QA,
            self::PRODUCT_AND_DOCS,
            self::DATA_AND_ANALYTICS,
        ];
    }
}
