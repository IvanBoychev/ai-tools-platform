<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify's challenge request that notices the 2FA is gone (Day 5, Stage 2, item 2).
 *
 * The password step stores `login.id` in a guest session, and Fortify's `challengedUser()` trusts
 * it. If the owner resets the user's 2FA in between, the user has no secret any more: a TOTP code
 * made Fortify decrypt `null` (a 500), a recovery code was a misleading 422 plus an
 * `auth.two_factor_challenge_failed` row, and after a new, still unconfirmed setup a valid code
 * for that secret logged the user in. `TwoFactorResetter` cannot clear that session: it deletes
 * sessions by `user_id` and this one is a guest's.
 *
 * Both the TOTP and the recovery path call `challengedUser()` first, so the check lives here:
 * a user without a **confirmed** 2FA ends the challenge with `409 {message, code}` and the stored
 * `login.id` is dropped. 409 and not 422: the state changed under the request, and the UI must not
 * take it for a wrong code (it reacts to the status and `code`, never to the text).
 *
 * Bound over Fortify's class in `FortifyServiceProvider`, which `TwoFactorAuthenticatedSessionController`
 * type-hints.
 */
class TwoFactorLoginRequest extends FortifyTwoFactorLoginRequest
{
    public const RESET_CODE = 'two_factor_reset';

    /**
     * @return User
     */
    public function challengedUser()
    {
        $user = parent::challengedUser();

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            $this->session()->forget(['login.id', 'login.remember']);

            throw new HttpResponseException(new JsonResponse([
                'message' => 'Двуфакторната защита е нулирана. Влез отново.',
                'code' => self::RESET_CODE,
            ], Response::HTTP_CONFLICT));
        }

        return $user;
    }
}
