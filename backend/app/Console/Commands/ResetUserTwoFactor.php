<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TwoFactorResetter;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Break-glass: clears a user's 2FA from the server console, for the case where the owner API
 * cannot be used, e.g. the only owner lost both the phone and the recovery codes. Whoever can run
 * it already has shell access to the application, which is the trust boundary for this command.
 * It writes `admin.two_factor_reset` with no actor and `{via: "console"}`.
 */
class ResetUserTwoFactor extends Command
{
    protected $signature = 'user:reset-two-factor {email : Email of the user whose 2FA is cleared}';

    protected $description = 'Clear a user\'s two-factor authentication (secret, recovery codes, confirmation)';

    public function handle(TwoFactorResetter $resetter): int
    {
        $user = User::query()->where('email', Str::lower((string) $this->argument('email')))->first();

        if ($user === null) {
            $this->components->error('No user with that email.');

            return self::FAILURE;
        }

        if (! $user->hasAnyTwoFactorData()) {
            $this->components->info("{$user->name} has no two-factor authentication. Nothing to do.");

            return self::SUCCESS;
        }

        if (! $this->confirm("Clear the two-factor authentication of {$user->name} <{$user->email}>?")) {
            $this->components->warn('Cancelled. Nothing was changed.');

            return self::FAILURE;
        }

        $resetter->reset($user, ['via' => 'console'], actor: null);

        $this->components->info('Two-factor authentication cleared. The user must set it up again to continue.');

        return self::SUCCESS;
    }
}
