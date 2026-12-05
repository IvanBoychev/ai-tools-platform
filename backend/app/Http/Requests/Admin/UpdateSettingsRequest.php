<?php

namespace App\Http\Requests\Admin;

use App\Enums\TwoFactorPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Body of `PUT /api/admin/settings`. Access is the `role:owner` route group plus `password.confirm`.
 */
class UpdateSettingsRequest extends FormRequest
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
            'two_factor_policy' => ['required', 'string', Rule::enum(TwoFactorPolicy::class)],
        ];
    }
}
