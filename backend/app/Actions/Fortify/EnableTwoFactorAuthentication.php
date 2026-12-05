<?php

namespace App\Actions\Fortify;

use App\Services\Settings;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication as FortifyEnableTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * Fortify's enable action with one hole closed: `force=true`.
 *
 * In Fortify 1.44, `POST /user/two-factor-authentication` with `force=true` replaces the secret
 * AND the recovery codes of a user who already has them, and does NOT clear
 * `two_factor_confirmed_at`. For a user with a confirmed 2FA that means "enabled" status on a secret
 * nobody has proved with a code, and the old authenticator stops working: a silent swap. Someone
 * with a stolen session and the password could use it to plant their own authenticator.
 *
 * So `force` is refused while a confirmed 2FA exists: for a user who must have 2FA with the same
 * message as disabling, for anyone else with "disable it first". `force` on an unconfirmed
 * setup (restart the setup, e.g. a lost QR) stays allowed: there is no confirmed 2FA to drop.
 * Without `force`, Fortify does nothing when a secret already exists.
 */
class EnableTwoFactorAuthentication extends FortifyEnableTwoFactorAuthentication
{
    public function __construct(TwoFactorAuthenticationProvider $provider, private readonly Settings $settings)
    {
        parent::__construct($provider);
    }

    public function __invoke($user, $force = false): void
    {
        if ($force === true && $user->hasEnabledTwoFactorAuthentication()) {
            throw ValidationException::withMessages(['two_factor' => [
                $this->settings->requiresTwoFactor($user)
                    ? DisableTwoFactorAuthentication::REQUIRED_MESSAGE
                    : 'Двуфакторната защита вече е включена. За да я смените, първо я изключете.',
            ]]);
        }

        parent::__invoke($user, $force);
    }
}
