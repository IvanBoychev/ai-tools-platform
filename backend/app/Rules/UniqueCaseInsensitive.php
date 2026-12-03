<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * The value must not exist in `table.column`, ignoring letter case.
 *
 * The check is done in the query (`LOWER(column) = ?`), so it behaves the same on every
 * database and does not depend on the column collation (MySQL's `utf8mb4_unicode_ci` is
 * case-insensitive, SQLite's default is not).
 *
 * Limitation: SQLite's `LOWER()` only folds ASCII letters, so on SQLite (tests) a Cyrillic
 * case variant is not detected here. MySQL folds all letters in the query and the collation.
 */
class UniqueCaseInsensitive implements ValidationRule
{
    public function __construct(
        private readonly string $table,
        private readonly string $column = 'name',
        private readonly ?int $ignoreId = null,
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return; // the `string` rule reports this
        }

        $wrappedColumn = DB::getQueryGrammar()->wrap($this->column);

        $exists = DB::table($this->table)
            ->whereRaw("LOWER({$wrappedColumn}) = ?", [mb_strtolower(trim($value))])
            ->when($this->ignoreId !== null, fn ($query) => $query->where('id', '!=', $this->ignoreId))
            ->exists();

        if ($exists) {
            $fail('validation.unique')->translate();
        }
    }
}
