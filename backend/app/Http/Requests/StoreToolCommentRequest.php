<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RequiresApprovedTool;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /api/tools/{tool}/comments`. Plain text, 1-1000 characters after the global trim (a whitespace-only
 * body becomes `null` and fails `required`). Only `body` is read: the author, the tool and the dates are not
 * the client's to choose.
 */
class StoreToolCommentRequest extends FormRequest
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
