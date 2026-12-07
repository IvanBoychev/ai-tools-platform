<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RequiresApprovedTool;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `GET /api/tools/{tool}/comments?page=`. Comments of a tool that is not approved are not shown (D3).
 */
class ToolCommentIndexRequest extends FormRequest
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
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
