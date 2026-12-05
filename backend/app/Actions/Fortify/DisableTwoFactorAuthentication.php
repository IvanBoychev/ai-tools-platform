<?php

namespace App\Actions\Fortify;

use App\Services\Settings;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;

/**
 * Fortify's disable action, refused for a user who must have 2FA (`docs/specs/day-4-security.md`,
 * D3): the owner always, everyone when the policy is `all`. Bound over Fortify's class in
 * `FortifyServiceProvider`, so `DELETE /user/two-factor-authentication` goes through it.
 *
 * The check is on the policy, not on whether a confirmed 2FA exists: a required user with an
 * unconfirmed setup also cannot "disable" (nothing to protect there, but the answer stays simple).
 */
class DisableTwoFactorAuthentication extends FortifyDisableTwoFactorAuthentication
{
    public const REQUIRED_MESSAGE = 'Двуфакторната защита е задължителна за вашия профил и не може да бъде изключена.';

    public function __construct(private readonly Settings $settings) {}

    public function __invoke($user): void
    {
        if ($this->settings->requiresTwoFactor($user)) {
            throw ValidationException::withMessages(['two_factor' => [self::REQUIRED_MESSAGE]]);
        }

        parent::__invoke($user);
    }
}
