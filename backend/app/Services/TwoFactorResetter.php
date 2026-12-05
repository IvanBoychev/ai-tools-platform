<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Clears a user's whole 2FA (secret, recovery codes, confirmation) and writes the
 * `admin.two_factor_reset` audit row in the same transaction. Used by the owner's API endpoint
 * and by the break-glass console command `user:reset-two-factor`.
 *
 * A reset is for a lost or stolen phone, so it also ends the user's sessions (rows of the
 * `sessions` table, with the `database` session driver) and rotates `remember_token`, which
 * invalidates remember-me cookies. Otherwise whoever holds the phone, logged in on it, keeps
 * the session for a user who does not need 2FA, or can enrol their own authenticator for one who does
 * (security review M1). The user logs in again with the password alone.
 */
class TwoFactorResetter
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Returns false (nothing written) when the user has no 2FA data at all.
     *
     * @param  array<string, mixed>  $metadata  e.g. `['via' => 'console']`, never secrets
     * @param  User|null  $actor  defaults to the user of the current request (null in the console)
     */
    public function reset(User $user, array $metadata = [], ?User $actor = null): bool
    {
        return DB::transaction(function () use ($user, $metadata, $actor): bool {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if (! $locked->hasAnyTwoFactorData()) {
                return false;
            }

            $locked->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'remember_token' => Str::random(60),
            ])->save();

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $locked->getKey())->delete();
            }

            $this->audit->log(AuditAction::AdminTwoFactorReset, $locked, $metadata, $actor);

            return true;
        });
    }
}
