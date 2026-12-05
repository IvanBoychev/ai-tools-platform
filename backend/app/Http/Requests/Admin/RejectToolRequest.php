<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Body of `POST /api/admin/tools/{tool}/reject`. Access is the `role:owner` route group and `ToolPolicy::review`.
 */
class RejectToolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // Laravel trims input and turns "" into null, so a reason of only spaces counts as missing.
        return [
            'reason' => ['required', 'string', 'max:500'],
            // The version the owner reviewed (see `ApproveToolRequest`).
            'updated_at' => ['required', 'date'],
        ];
    }
}
