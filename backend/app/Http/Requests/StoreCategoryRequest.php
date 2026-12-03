<?php

namespace App\Http\Requests;

use App\Models\Category;
use App\Rules\SluggableName;
use App\Rules\UniqueCaseInsensitive;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class StoreCategoryRequest extends FormRequest
{
    /**
     * Any logged-in user may create a category (the route is behind `auth:sanctum`).
     */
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
            'name' => ['required', 'string', 'max:60', new SluggableName(80), new UniqueCaseInsensitive('categories', 'name')],
        ];
    }

    /**
     * Two different names can produce the same slug ("Code Review" and "code-review"),
     * which the unique slug column would reject with a 500. Report it as a duplicate name.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('name')) {
                    return;
                }

                if (Category::where('slug', Str::slug((string) $this->input('name')))->exists()) {
                    $validator->errors()->add('name', trans('validation.unique', [
                        'attribute' => trans('validation.attributes.name'),
                    ]));
                }
            },
        ];
    }
}
