<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Rules\SluggableName;
use App\Rules\UniqueCaseInsensitive;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates the fields of a tool (create and, via the subclass, update).
 *
 * Authorization is done by the `can` middleware on the route, so a forbidden user gets a
 * 403 before any validation runs. Screenshots arrive as `images[]` in a multipart body.
 */
class StoreToolRequest extends FormRequest
{
    public const MAX_IMAGES = 5;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', new UniqueCaseInsensitive('tools', 'name', $this->ignoreToolId())],
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'documentation_url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'description' => ['required', 'string', 'max:1000'],
            'usage' => ['required', 'string', 'max:20000'],
            'examples' => ['nullable', 'string', 'max:20000'],
            'category_ids' => ['required', 'array', 'min:1'],
            'category_ids.*' => ['integer', 'distinct', 'exists:categories,id'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['distinct', Rule::enum(Role::class)],
            'tags' => ['nullable', 'array', 'max:10'],
            'tags.*' => ['string', 'max:40', new SluggableName(60)],
            'images' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            // `image` already rejects SVG; `mimes` pins the allowed extensions explicitly.
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * The total number of images after the change must stay within the limit:
     * images that stay + new images. Only checked when the list itself is valid.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $images = $this->file('images');

                if (! is_array($images) || $validator->errors()->has('images')) {
                    return;
                }

                $remaining = $this->existingImageCount() - count($this->removableImageIds());

                if ($remaining + count($images) > self::MAX_IMAGES) {
                    $validator->errors()->add('images', trans('validation.images_total', ['max' => self::MAX_IMAGES]));
                }
            },
        ];
    }

    /**
     * How many images the tool has before this request (0 on create).
     */
    protected function existingImageCount(): int
    {
        return 0;
    }

    /**
     * Ids of existing images this request removes (none on create).
     *
     * @return list<int>
     */
    protected function removableImageIds(): array
    {
        return [];
    }

    /**
     * The id of the tool being updated, ignored by the unique-name check (null on create).
     */
    protected function ignoreToolId(): ?int
    {
        return null;
    }

    /**
     * Clean up the tag list before validation: trim, drop empty entries and collapse
     * duplicates by slug ("AI" and "ai" are the same tag; the first spelling wins).
     * Non-string entries are kept so the `string` rule rejects them.
     */
    protected function prepareForValidation(): void
    {
        $tags = $this->input('tags');

        if (! is_array($tags)) {
            return;
        }

        $seenSlugs = [];
        $cleaned = [];

        foreach ($tags as $tag) {
            if ($tag === null) {
                continue;
            }

            if (is_string($tag)) {
                $tag = trim($tag);

                if ($tag === '') {
                    continue;
                }

                $slug = Str::slug($tag);

                if (isset($seenSlugs[$slug])) {
                    continue;
                }

                $seenSlugs[$slug] = true;
            }

            $cleaned[] = $tag;
        }

        $this->merge(['tags' => $cleaned]);
    }
}
