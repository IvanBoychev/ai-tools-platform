<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\User;
use App\Services\CacheInvalidator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ToolSeeder extends Seeder
{
    private const OWNER_EMAIL = 'ivan@admin.local';

    /**
     * Create (or update) a set of well-known AI tools. Safe to run repeatedly.
     *
     * Needs CategorySeeder to have run. Creators are the seeded users from UserSeeder;
     * a tool whose user does not exist simply gets no creator.
     *
     * Most tools are approved; a few are pending or rejected (from different roles) so the
     * approval queue and the visibility rules have something to show. Reviewed tools are
     * reviewed by the seeded owner, when that user exists.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('ToolSeeder creates demo data and must not run in production.');
        }

        DB::transaction(function (): void {
            $categoryIds = Category::pluck('id', 'slug');
            $creators = User::pluck('id', 'email');

            foreach ($this->tools() as $data) {
                $tool = Tool::firstOrNew(['name' => $data['name']]);
                $tool->fill([
                    'url' => $data['url'],
                    'documentation_url' => $data['documentation_url'],
                    'description' => $data['description'],
                    'usage' => $data['usage'],
                    'examples' => $data['examples'],
                ]);
                $tool->creator()->associate($creators[$data['creator']] ?? null);
                $this->applyStatus($tool, $data['status'] ?? ToolStatus::Approved, $data['rejection_reason'] ?? null, $creators[self::OWNER_EMAIL] ?? null);
                $tool->save();

                $tool->categories()->sync(array_map(
                    fn (string $name): int => $categoryIds[Str::slug($name)]
                        ?? throw new RuntimeException("Category \"{$name}\" is missing. Run CategorySeeder first."),
                    $data['categories'],
                ));

                $tool->tags()->sync(array_map(
                    fn (string $name): int => Tag::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id,
                    $data['tags'],
                ));

                // ToolRole has no primary key, so replace the rows with query-level calls.
                $tool->roles()->delete();
                $tool->roles()->createMany(array_map(
                    fn (Role $role): array => ['role' => $role],
                    $data['roles'],
                ));
            }

            // Seeding writes straight to the database: drop the cached counts after the commit.
            app(CacheInvalidator::class)->forgetToolCaches();
        });
    }

    /**
     * Set the review fields (they are not mass-assignable). `reviewed_at` stays as it was
     * when the status does not change, so running the seeder again changes nothing.
     */
    private function applyStatus(Tool $tool, ToolStatus $status, ?string $rejectionReason, ?int $ownerId): void
    {
        $statusChanged = $tool->status !== $status;

        $tool->status = $status;
        $tool->rejection_reason = $status === ToolStatus::Rejected ? $rejectionReason : null;

        if ($status === ToolStatus::Pending) {
            $tool->reviewed_by = null;
            $tool->reviewed_at = null;

            return;
        }

        $tool->reviewed_by = $ownerId;

        if ($statusChanged || $tool->reviewed_at === null) {
            $tool->reviewed_at = now();
        }
    }

    /**
     * @return list<array{
     *     name: string,
     *     url: string,
     *     documentation_url: ?string,
     *     description: string,
     *     usage: string,
     *     examples: ?string,
     *     creator: string,
     *     categories: list<string>,
     *     roles: list<Role>,
     *     tags: list<string>,
     *     status?: ToolStatus,
     *     rejection_reason?: string,
     * }>
     */
    private function tools(): array
    {
        return [
            [
                'name' => 'ChatGPT',
                'url' => 'https://chatgpt.com',
                'documentation_url' => 'https://help.openai.com',
                'description' => 'Универсален AI чат асистент от OpenAI за въпроси, писане, анализ и програмиране.',
                'usage' => "1. Отворете chatgpt.com и влезте в профила си.\n2. Опишете задачата си възможно най-конкретно: контекст, цел и желан формат на отговора.\n3. Уточнявайте с последващи съобщения вместо да започвате отначало.\n\n**Съвет:** не поставяйте поверителни данни или ключове в чата.",
                'examples' => "- „Обясни ми тази грешка и как да я поправя“ и поставяте stack trace.\n- „Напиши тест сценарии за форма за вход“.\n- „Обобщи този документ в 5 точки“.",
                'creator' => 'ivan@admin.local',
                'categories' => [CategorySeeder::CHAT_AND_WRITING, CategorySeeder::DATA_AND_ANALYTICS],
                'roles' => [Role::Owner, Role::Backend, Role::Frontend, Role::Pm, Role::Qa, Role::Designer],
                'tags' => ['llm', 'chat', 'writing'],
            ],
            [
                'name' => 'Claude',
                'url' => 'https://claude.ai',
                'documentation_url' => 'https://docs.claude.com',
                'description' => 'AI асистент от Anthropic, силен в дълги текстове, анализ на документи и работа с код.',
                'usage' => "1. Влезте в claude.ai.\n2. Прикачете документ или поставете код и опишете какво искате.\n3. За по-големи задачи дайте инструкции стъпка по стъпка.\n\nМожете да го ползвате и през **Claude Code** в терминала.",
                'examples' => "- „Направи преглед на този pull request и посочи рисковете“.\n- „Преобразувай тези бележки в спецификация“.\n- „Обясни кода в този файл на джуниър разработчик“.",
                'creator' => 'ivan@admin.local',
                'categories' => [CategorySeeder::CHAT_AND_WRITING, CategorySeeder::CODE_ASSISTANTS],
                'roles' => [Role::Owner, Role::Backend, Role::Frontend, Role::Pm],
                'tags' => ['llm', 'chat', 'code-review'],
            ],
            [
                'name' => 'GitHub Copilot',
                'url' => 'https://github.com/features/copilot',
                'documentation_url' => 'https://docs.github.com/copilot',
                'description' => 'AI помощник за програмиране, който допълва код в редактора и отговаря на въпроси за проекта.',
                'usage' => "1. Инсталирайте разширението за Copilot във вашия редактор.\n2. Влезте с GitHub акаунт с активен абонамент.\n3. Пишете коментар или начало на функция и приемете предложението с `Tab`.\n\nИзползвайте Copilot Chat за обяснения и рефакториране.",
                'examples' => "- Коментар `// parse ISO date and return a Date` генерира цяла функция.\n- В чата: „Напиши unit тестове за тази функция“.",
                'creator' => 'petar@backend.local',
                'categories' => [CategorySeeder::CODE_ASSISTANTS],
                'roles' => [Role::Backend, Role::Frontend, Role::Qa],
                'tags' => ['code-completion', 'ide', 'github'],
            ],
            [
                'name' => 'Cursor',
                'url' => 'https://cursor.com',
                'documentation_url' => 'https://docs.cursor.com',
                'description' => 'Редактор на код с вградени AI функции: чат с достъп до проекта, редакции на няколко файла и агентен режим.',
                'usage' => "1. Изтеглете Cursor и отворете папката на проекта.\n2. Използвайте чата, за да задавате въпроси за кодовата база.\n3. Опишете промяната и прегледайте предложените редакции, преди да ги приемете.\n\nДобавете правила за проекта, за да следва вашите конвенции.",
                'examples' => "- „Добави валидация на формата и покажи грешките на български“.\n- „Къде се обработва автентикацията?“.",
                'creator' => 'elena@frontend.local',
                'categories' => [CategorySeeder::CODE_ASSISTANTS],
                'roles' => [Role::Backend, Role::Frontend],
                'tags' => ['code-completion', 'ide', 'agent'],
            ],
            [
                'name' => 'Figma AI',
                'url' => 'https://www.figma.com/ai/',
                'documentation_url' => 'https://help.figma.com',
                'description' => 'AI функции във Figma за бързи първи варианти на дизайн, преименуване на слоеве и търсене по изображение.',
                'usage' => "1. Отворете файл във Figma с достъп до AI функциите.\n2. Използвайте действията за AI в менюто, за да генерирате или подредите елементи.\n3. Винаги преглеждайте и довършвайте резултата ръчно.\n\nПодходящо е за идеи в ранен етап, не за финален дизайн.",
                'examples' => "- Генериране на първи вариант на екран от кратко описание.\n- Автоматично преименуване на стотици слоеве.",
                'creator' => 'nikoleta@designer.local',
                'categories' => [CategorySeeder::DESIGN_AND_IMAGES],
                'roles' => [Role::Designer, Role::Frontend, Role::Pm],
                'tags' => ['design', 'prototyping'],
            ],
            [
                'name' => 'Midjourney',
                'url' => 'https://www.midjourney.com',
                'documentation_url' => 'https://docs.midjourney.com',
                'description' => 'Генератор на изображения от текстово описание, подходящ за визуални идеи, илюстрации и мудбордове.',
                'usage' => "1. Влезте в midjourney.com.\n2. Опишете сцената, стила и настроението в подканата.\n3. Изберете вариант и го увеличете или променете с нова подкана.\n\nПроверявайте лиценза преди да ползвате изображение в продукт.",
                'examples' => "- „минималистична илюстрация на екип, който работи с AI, пастелни цветове“.\n- Мудборд за нов раздел от приложението.",
                'creator' => 'nikoleta@designer.local',
                'categories' => [CategorySeeder::DESIGN_AND_IMAGES],
                'roles' => [Role::Designer, Role::Pm],
                'tags' => ['image-generation', 'design'],
            ],
            [
                'name' => 'Notion AI',
                'url' => 'https://www.notion.com/product/ai',
                'documentation_url' => 'https://www.notion.com/help',
                'description' => 'AI асистент в Notion за обобщаване на страници, писане на документация и търсене в работното пространство.',
                'usage' => "1. Отворете страница в Notion и извикайте AI с `Space` на празен ред.\n2. Изберете действие: обобщение, подобряване на текст или превод.\n3. Попитайте асистента за информация от други страници в работното пространство.",
                'examples' => "- Обобщение на протокол от среща в списък със задачи.\n- Чернова на документ с изисквания по кратко описание.",
                'creator' => 'maria@pm.local',
                'categories' => [CategorySeeder::PRODUCT_AND_DOCS, CategorySeeder::CHAT_AND_WRITING],
                'roles' => [Role::Pm, Role::Designer, Role::Owner],
                'tags' => ['documentation', 'writing', 'summarization'],
            ],
            [
                'name' => 'Testim',
                'url' => 'https://www.testim.io',
                'documentation_url' => null,
                'description' => 'Платформа за автоматизирани UI тестове, която използва AI, за да поддържа стабилни локатори на елементи.',
                'usage' => "1. Запишете тестов сценарий в браузъра с рекордера.\n2. Добавете проверки (assertions) към ключовите стъпки.\n3. Пускайте тестовете в CI; AI локаторите намаляват чупенето при промени в интерфейса.",
                'examples' => '- Запис на сценарий „вход и добавяне на инструмент“ и пускането му при всеки release.',
                'creator' => 'georgi@qa.local',
                'categories' => [CategorySeeder::TESTING_AND_QA],
                'roles' => [Role::Qa, Role::Frontend],
                'tags' => ['testing', 'automation', 'e2e'],
            ],
            // Waiting for the owner's review.
            [
                'name' => 'Perplexity',
                'url' => 'https://www.perplexity.ai',
                'documentation_url' => 'https://docs.perplexity.ai',
                'description' => 'AI търсачка, която отговаря на въпроси с посочени източници, подходяща за бързо проучване.',
                'usage' => "1. Отворете perplexity.ai и задайте въпроса си като изречение.\n2. Проверете посочените източници, преди да разчитате на отговора.\n3. Уточнявайте с допълнителни въпроси в същата сесия.",
                'examples' => "- „Какви са разликите между Sanctum и Passport?“.\n- Проучване на конкурентни продукти за нова функция.",
                'creator' => 'maria@pm.local',
                'categories' => [CategorySeeder::DATA_AND_ANALYTICS, CategorySeeder::CHAT_AND_WRITING],
                'roles' => [Role::Pm, Role::Owner, Role::Designer],
                'tags' => ['search', 'research', 'llm'],
                'status' => ToolStatus::Pending,
            ],
            [
                'name' => 'v0',
                'url' => 'https://v0.dev',
                'documentation_url' => 'https://v0.dev/docs',
                'description' => 'Генератор на React интерфейси от текстово описание, подходящ за бързи първи варианти на екрани.',
                'usage' => "1. Опишете екрана или компонента, който искате.\n2. Прегледайте генерирания код и визуалния резултат.\n3. Копирайте кода в проекта и го приведете към нашите дизайн токени.",
                'examples' => "- „Таблица с филтри и странициране в тъмна тема“.\n- Първи вариант на форма за вход.",
                'creator' => 'elena@frontend.local',
                'categories' => [CategorySeeder::CODE_ASSISTANTS, CategorySeeder::DESIGN_AND_IMAGES],
                'roles' => [Role::Frontend, Role::Designer],
                'tags' => ['ui', 'code-generation', 'prototyping'],
                'status' => ToolStatus::Pending,
            ],
            [
                'name' => 'Postbot',
                'url' => 'https://www.postman.com/product/postbot/',
                'documentation_url' => null,
                'description' => 'AI помощник в Postman за писане на тестове към API заявки и обяснение на отговорите.',
                'usage' => "1. Отворете заявка в Postman и извикайте Postbot.\n2. Поискайте тестове за статус кода и структурата на отговора.\n3. Прегледайте генерираните проверки и ги добавете към колекцията.",
                'examples' => '- „Добави тестове за отговора на GET /api/tools“.',
                'creator' => 'georgi@qa.local',
                'categories' => [CategorySeeder::TESTING_AND_QA],
                'roles' => [Role::Qa, Role::Backend],
                'tags' => ['api', 'testing', 'automation'],
                'status' => ToolStatus::Pending,
            ],
            // Rejected, with a reason the author sees.
            [
                'name' => 'Tabnine',
                'url' => 'https://www.tabnine.com',
                'documentation_url' => 'https://docs.tabnine.com',
                'description' => 'Помощник за допълване на код в редактора, който може да работи и локално.',
                'usage' => "1. Инсталирайте разширението за редактора си.\n2. Влезте в профила си.\n3. Приемайте предложенията с `Tab`.",
                'examples' => null,
                'creator' => 'petar@backend.local',
                'categories' => [CategorySeeder::CODE_ASSISTANTS],
                'roles' => [Role::Backend, Role::Frontend],
                'tags' => ['code-completion', 'ide'],
                'status' => ToolStatus::Rejected,
                'rejection_reason' => 'Вече имаме GitHub Copilot и Cursor за допълване на код. Добавете сравнение, ако смятате, че Tabnine дава нещо различно.',
            ],
            [
                'name' => 'Uizard',
                'url' => 'https://uizard.io',
                'documentation_url' => null,
                'description' => 'Инструмент за превръщане на скици и текстови описания в прототипи на екрани.',
                'usage' => "1. Качете скица или опишете екрана.\n2. Редактирайте генерирания прототип.\n3. Споделете връзка за преглед с екипа.",
                'examples' => null,
                'creator' => 'nikoleta@designer.local',
                'categories' => [CategorySeeder::DESIGN_AND_IMAGES],
                'roles' => [Role::Designer, Role::Pm],
                'tags' => ['design', 'prototyping'],
                'status' => ToolStatus::Rejected,
                'rejection_reason' => 'Описанието не обяснява как се ползва в нашия процес. Допълнете „Как се използва“ с конкретни стъпки.',
            ],
        ];
    }
}
