<?php

namespace Database\Seeders;

use App\Enums\ToolStatus;
use App\Models\Tool;
use App\Models\ToolComment;
use App\Models\ToolRating;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Demo ratings and comments (Day 5, Stage 4a), so the tool page and the cards have something to show.
 *
 * - Approved tools only: a tool that is pending or rejected gets nothing, and neither does a tool that is
 *   not in the database. Nobody rates their own tool (the API refuses it too).
 * - Safe to run repeatedly: ratings are upserted on `(tool_id, user_id)`, a comment is found by tool, author
 *   and text before it is created, and nothing seeded is ever changed or deleted. Rows people add themselves
 *   (e2e runs, manual tries) are left alone.
 * - `Testim` (approved) stays without any, on purpose: the empty state ("Още няма оценки", "Още няма
 *   коментари") needs a tool to show it on.
 * - Needs UserSeeder and ToolSeeder first. `twofa@qa.local` is not used (it belongs to the 2FA flow tests).
 * - Not cached anywhere (D3), so no cache is forgotten here.
 */
class ToolFeedbackSeeder extends Seeder
{
    /**
     * Rating per tool and user email.
     *
     * @var array<string, array<string, int>>
     */
    private const RATINGS = [
        'ChatGPT' => ['elena@frontend.local' => 5, 'petar@backend.local' => 4, 'georgi@qa.local' => 3, 'maria@pm.local' => 4, 'nikoleta@designer.local' => 5],
        'Claude' => ['petar@backend.local' => 5, 'elena@frontend.local' => 5, 'nikoleta@designer.local' => 4, 'maria@pm.local' => 5],
        'GitHub Copilot' => ['elena@frontend.local' => 4, 'ivan@admin.local' => 4, 'georgi@qa.local' => 3, 'maria@pm.local' => 4],
        'Cursor' => ['petar@backend.local' => 5, 'georgi@qa.local' => 4, 'ivan@admin.local' => 4, 'nikoleta@designer.local' => 3],
        'Figma AI' => ['elena@frontend.local' => 4, 'maria@pm.local' => 4, 'ivan@admin.local' => 3],
        'Midjourney' => ['maria@pm.local' => 5, 'elena@frontend.local' => 4, 'petar@backend.local' => 3],
        'Notion AI' => ['ivan@admin.local' => 4, 'georgi@qa.local' => 5, 'elena@frontend.local' => 4],
    ];

    /**
     * Comments: tool name, author email, text, and how long ago (minutes). Newest of a tool last in this list
     * does not matter, the API sorts by date. The Copilot author answers on their own tool, the Cursor
     * one has a line break (it is shown with `white-space: pre-line`).
     *
     * @var list<array{0: string, 1: string, 2: string, 3: int}>
     */
    private const COMMENTS = [
        ['ChatGPT', 'elena@frontend.local', 'Ползвам го всеки ден за чернови на имейли и за обяснения на непознат код.', 60 * 24 * 6],
        ['ChatGPT', 'petar@backend.local', 'Добър за бързи въпроси, но проверявайте SQL заявките, които предлага.', 60 * 24 * 4 + 35],
        ['ChatGPT', 'georgi@qa.local', 'За тестови сценарии върши работа, но понякога измисля функционалности, които ги няма.', 60 * 26],
        ['Claude', 'petar@backend.local', 'Най-добрият ми избор за преглед на код и рефакториране на по-големи класове.', 60 * 24 * 5],
        ['Claude', 'nikoleta@designer.local', 'Помага ми да изглаждам текстовете в интерфейса – особено на български.', 60 * 3 + 10],
        ['GitHub Copilot', 'elena@frontend.local', 'Автодовършването в тестовете спестява много време.', 60 * 24 * 3],
        ['GitHub Copilot', 'petar@backend.local', 'Пробвайте и чата в IDE-то – отговаря и на въпроси за целия проект.', 60 * 24 * 2],
        ['Cursor', 'georgi@qa.local', "Плюсове: бърз и точен.\nМинуси: платен план за екипи.", 60 * 8],
        ['Figma AI', 'maria@pm.local', 'Добър за първи варианти на екрани. Окончателният вид пак е ръчна работа.', 60 * 24],
        ['Midjourney', 'elena@frontend.local', 'Страхотен за идеи и настроение, но текст върху картинките още не става.', 45],
        ['Notion AI', 'georgi@qa.local', 'Обобщенията на срещите са полезни, проверявам само имената и сроковете.', 60 * 24 * 7],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('ToolFeedbackSeeder creates demo data and must not run in production.');
        }

        DB::transaction(function (): void {
            $users = User::pluck('id', 'email');
            $tools = Tool::approved()->get()->keyBy('name');

            $this->seedRatings($tools->all(), $users->all());
            $this->seedComments($tools->all(), $users->all());
        });
    }

    /**
     * @param  array<string, Tool>  $tools  approved tools by name
     * @param  array<string, int>  $users  user ids by email
     */
    private function seedRatings(array $tools, array $users): void
    {
        $rows = [];

        foreach (self::RATINGS as $toolName => $byEmail) {
            $tool = $tools[$toolName] ?? null;

            foreach ($byEmail as $email => $rating) {
                $userId = $users[$email] ?? null;

                // Not approved or missing tool, missing user, or the tool's own author: nothing to seed.
                if ($tool === null || $userId === null || $tool->user_id === $userId) {
                    continue;
                }

                $rows[] = ['tool_id' => $tool->id, 'user_id' => $userId, 'rating' => $rating];
            }
        }

        if ($rows !== []) {
            // `rating` is the only column updated: running again restores a seeded value, nothing else changes.
            ToolRating::query()->upsert($rows, ['tool_id', 'user_id'], ['rating']);
        }
    }

    /**
     * @param  array<string, Tool>  $tools  approved tools by name
     * @param  array<string, int>  $users  user ids by email
     */
    private function seedComments(array $tools, array $users): void
    {
        foreach (self::COMMENTS as [$toolName, $email, $body, $minutesAgo]) {
            $tool = $tools[$toolName] ?? null;
            $userId = $users[$email] ?? null;

            if ($tool === null || $userId === null || $tool->status !== ToolStatus::Approved) {
                continue;
            }

            $exists = ToolComment::query()
                ->where('tool_id', $tool->id)
                ->where('user_id', $userId)
                ->where('body', $body)
                ->exists();

            if ($exists) {
                continue;
            }

            $comment = new ToolComment(['body' => $body]);
            $comment->tool()->associate($tool);
            $comment->user_id = $userId; // an id from the seeded users, not a request
            $comment->created_at = $comment->updated_at = now()->subMinutes($minutesAgo);
            $comment->save();
        }
    }
}
