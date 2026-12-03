<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * The name must produce a usable slug: not empty (e.g. "!!!") and not longer than the
 * slug column. Cyrillic is transliterated, so a slug can be longer than the name.
 */
class SluggableName implements ValidationRule
{
    public function __construct(private readonly int $maxSlugLength) {}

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

        $slug = Str::slug($value);

        if ($slug === '') {
            $fail('validation.slug_empty')->translate();
        } elseif (strlen($slug) > $this->maxSlugLength) {
            $fail('validation.slug_too_long')->translate(['max' => $this->maxSlugLength]);
        }
    }
}
