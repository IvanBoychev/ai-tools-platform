<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TwoFactorPolicy;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;

/**
 * System settings for the owner (`role:owner` route group). Today: the 2FA policy.
 * `PUT` also needs a recent password confirmation (`password.confirm`, 423 without it).
 */
class SettingsController extends Controller
{
    public function show(Settings $settings): JsonResponse
    {
        return $this->respond($settings->twoFactorPolicy());
    }

    public function update(UpdateSettingsRequest $request, Settings $settings): JsonResponse
    {
        $settings->updateTwoFactorPolicy(TwoFactorPolicy::from($request->validated('two_factor_policy')));

        return $this->respond($settings->twoFactorPolicy());
    }

    private function respond(TwoFactorPolicy $policy): JsonResponse
    {
        return response()->json([
            'two_factor_policy' => ['value' => $policy->value, 'label' => $policy->label()],
        ]);
    }
}
