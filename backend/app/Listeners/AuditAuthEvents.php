<?php

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Writes the authentication events of `docs/specs/day-4-security.md` (D7) to the audit log.
 *
 * NEVER read these from the events, even though they carry them:
 *  - `Failed::$credentials['password']` (the password that was tried),
 *  - `RecoveryCodeReplaced::$code` (the plain recovery code that was just used),
 *  - the request's `code`, `recovery_code` or `password` input.
 * Only user ids, the lowercased login email of a failed attempt, and flags go into metadata.
 *
 * Registered with `Event::subscribe()` in `AppServiceProvider`. The methods are not called
 * `handle*`, so Laravel's event discovery does not register them a second time.
 */
class AuditAuthEvents
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Request $request,
    ) {}

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Failed::class => 'onLoginFailed',
            Logout::class => 'onLogout',
            TwoFactorAuthenticationFailed::class => 'onChallengeFailed',
            RecoveryCodeReplaced::class => 'onRecoveryCodeUsed',
            TwoFactorAuthenticationConfirmed::class => 'onTwoFactorEnabled',
            TwoFactorAuthenticationDisabled::class => 'onTwoFactorDisabled',
            RecoveryCodesGenerated::class => 'onRecoveryCodesRegenerated',
        ];
    }

    /** A login that is complete: the password and, if the user has 2FA, the challenge. */
    public function onLogin(Login $event): void
    {
        $this->forUser(AuditAction::AuthLogin, $event->user, ['remember' => $event->remember]);
    }

    /**
     * A wrong password or an unknown email (Fortify fires this from its 2FA-aware login step too,
     * so it also covers users who have 2FA). No user: the account is not proven. The typed value is
     * kept only when it is a valid email address (lowercased, at most 255 characters): people do
     * paste a password into the email field, and a non-email value must never reach the log.
     */
    public function onLoginFailed(Failed $event): void
    {
        $typed = $event->credentials['email'] ?? null;
        $email = is_string($typed) && mb_strlen($typed) <= 255 && filter_var($typed, FILTER_VALIDATE_EMAIL) !== false
            ? Str::lower($typed)
            : null;

        $this->audit->log(AuditAction::AuthLoginFailed, null, $email === null
            ? ['email' => null, 'email_invalid' => true]
            : ['email' => $email], actor: null);
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->forUser(AuditAction::AuthLogout, $event->user);
        }
    }

    /** A wrong TOTP or recovery code in the login challenge. The code itself is never stored. */
    public function onChallengeFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->forUser(AuditAction::AuthTwoFactorChallengeFailed, $event->user, [
            'method' => $this->request->filled('recovery_code') ? 'recovery_code' : 'totp',
        ]);
    }

    /** A recovery code logged the user in (Fortify then replaces it with a new one). */
    public function onRecoveryCodeUsed(RecoveryCodeReplaced $event): void
    {
        $this->forUser(AuditAction::AuthRecoveryCodeUsed, $event->user);
    }

    /**
     * The moment a 2FA takes effect: the user proved the secret with a code. Fortify's
     * `TwoFactorAuthenticationEnabled` (the secret was only generated) is not logged on purpose.
     */
    public function onTwoFactorEnabled(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->forUser(AuditAction::AuthTwoFactorEnabled, $event->user);
    }

    public function onTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->forUser(AuditAction::AuthTwoFactorDisabled, $event->user);
    }

    public function onRecoveryCodesRegenerated(RecoveryCodesGenerated $event): void
    {
        $this->forUser(AuditAction::AuthRecoveryCodesRegenerated, $event->user);
    }

    /**
     * The user is both the actor and the subject (the account the event is about).
     *
     * @param  array<string, mixed>  $metadata
     */
    private function forUser(AuditAction $action, mixed $user, array $metadata = []): void
    {
        if ($user instanceof User) {
            $this->audit->log($action, $user, $metadata, $user);
        }
    }
}
