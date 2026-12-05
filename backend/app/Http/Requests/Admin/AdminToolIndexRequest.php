<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Enums\ToolStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query string of `GET /api/admin/tools`: one value per filter. Access is the `role:owner` route group.
 */
class AdminToolIndexRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::enum(ToolStatus::class)],
            'category' => ['nullable', 'string', 'max:80'],
            // The role of the tool's author.
            'role' => ['nullable', 'string', Rule::enum(Role::class)],
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
