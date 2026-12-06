<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RequiresApprovedTool;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `PATCH /api/comments/{comment}`. Same body rules as a new comment; the author-only rule is
 * `ToolCommentPolicy::update` (route `can`).
 */
class UpdateToolCommentRequest extends FormRequest
{
    use RequiresApprovedTool;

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
            'body' => ['required', 'string', 'max:1000'],
        ];
    }
}
