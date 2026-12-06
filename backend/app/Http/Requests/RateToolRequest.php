<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RequiresApprovedTool;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `PUT /api/tools/{tool}/rating`. Who may rate is `ToolPolicy::rate` (route `can`), which tool is
 * `RequiresApprovedTool`. Only `rating` is read: the rater and the tool come from the session and the route.
 */
class RateToolRequest extends FormRequest
{
    use RequiresApprovedTool;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * `integer:strict` accepts only a real integer: a JSON number. `"5"`, `5.0`, `3.5` and `true` are 422.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer:strict', 'between:1,5'],
        ];
    }
}
