<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\TwoFactorResetter;
use Illuminate\Validation\ValidationException;

/**
 * `POST /api/admin/users/{user}/two-factor/reset`: the owner clears another user's 2FA.
 * Route middleware: `role:owner`, `two-factor.required`, the `resetTwoFactor` policy (not oneself)
 * and `password.confirm` (423 without a recent password confirmation).
 */
class UserTwoFactorResetController extends Controller
{
    public function __invoke(User $user, TwoFactorResetter $resetter): UserResource
    {
        if (! $resetter->reset($user, ['via' => 'api'])) {
            throw ValidationException::withMessages([
                'user' => ['Потребителят няма включена двуфакторна защита.'],
            ]);
        }

        return new UserResource($user->refresh());
    }
}
