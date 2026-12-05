<?php

namespace App\Actions\Fortify;

use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Actions\ConfirmPassword as FortifyConfirmPassword;

/**
 * Fortify's password confirmation with a limit on wrong passwords (`docs/specs/day-4-security.md`,
 * D10): Fortify adds none, so a stolen session could guess the password through
 * `POST /user/confirm-password`. 5 wrong passwords per minute per user, then 429 with `Retry-After`
 * (answered in Bulgarian by the handler in `bootstrap/app.php`). A correct password clears the count.
 * Bound over Fortify's class in `FortifyServiceProvider`.
 */
class ConfirmPassword extends FortifyConfirmPassword
{
    private const MAX_WRONG_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function __invoke(StatefulGuard $guard, $user, ?string $password = null): bool
    {
        $key = 'confirm-password:'.$user->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, self::MAX_WRONG_ATTEMPTS)) {
            throw new ThrottleRequestsException(
                headers: ['Retry-After' => RateLimiter::availableIn($key)],
            );
        }

        $confirmed = parent::__invoke($guard, $user, $password);

        if ($confirmed) {
            RateLimiter::clear($key);
        } else {
            RateLimiter::hit($key, self::DECAY_SECONDS);
        }

        return (bool) $confirmed;
    }
}
