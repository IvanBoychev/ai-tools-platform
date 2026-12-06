<?php

namespace App\Support;

use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Turns a unique-index violation the validator could not see into the field error the user should get
 * (Day 5, Stage 2b, item 7). Validation checks `unique` before the write, so a violation here means
 * another request won the race in between, or a stored row the check does not match (a tag with the
 * same name under another slug). Without this the user gets a 500.
 *
 * Only indexes listed in `FIELDS` are answered. A violation of any other index (a pivot table's
 * primary key, say) is a bug and stays a reported 500 on purpose.
 *
 * The two databases name the violation differently, and the exception is the same class:
 * - MySQL: `Duplicate entry 'x' for key 'tools.tools_name_unique'`; the framework parses the index
 *   into `$e->index`;
 * - SQLite: `UNIQUE constraint failed: tools.name`; no index name, so it is rebuilt as Laravel
 *   names it, `{table}_{column}_unique` (the tests run on SQLite, CI runs on MySQL).
 */
final class UniqueViolation
{
    /**
     * Index name => the request field the error belongs to.
     */
    private const FIELDS = [
        'categories_name_unique' => 'name',
        'categories_slug_unique' => 'name', // "Code Review" and "code-review" are the same slug
        'tools_name_unique' => 'name',
        'tags_name_unique' => 'tags',
        'tags_slug_unique' => 'tags',
    ];

    /**
     * The validation errors for this violation (`field => [message]`), or null when the index is not one we answer.
     *
     * @return array<string, list<string>>|null
     */
    public static function errors(UniqueConstraintViolationException $exception): ?array
    {
        $index = self::indexOf($exception);
        $field = $index === null ? null : (self::FIELDS[$index] ?? null);

        if ($field === null) {
            return null;
        }

        return [$field => [
            $field === 'tags'
                ? trans('validation.tag_name_taken')
                : trans('validation.unique', ['attribute' => trans('validation.attributes.name')]),
        ]];
    }

    private static function indexOf(UniqueConstraintViolationException $exception): ?string
    {
        if ($exception->index !== null) {
            return $exception->index;
        }

        // A composite key lists several columns ("a.x, a.y"): only the first is read, and no such index is mapped.
        if (preg_match('/UNIQUE constraint failed: (\w+)\.(\w+)/', $exception->getMessage(), $matches) === 1) {
            return "{$matches[1]}_{$matches[2]}_unique";
        }

        return null;
    }
}
