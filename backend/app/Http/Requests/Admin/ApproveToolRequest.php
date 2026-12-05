<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Body of `POST /api/admin/tools/{tool}/approve`: the `updated_at` of the tool as the owner saw it.
 * Access is the `role:owner` route group and `ToolPolicy::review`.
 */
class ApproveToolRequest extends FormRequest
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
        return [
            // The version the owner reviewed. An edit changes `updated_at` (a review does not), so a
            // tool edited after the owner opened it is refused with 409 instead of approved unseen.
            'updated_at' => ['required', 'date'],
        ];
    }
}
