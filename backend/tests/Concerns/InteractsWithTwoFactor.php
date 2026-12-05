<?php

namespace Tests\Concerns;

use App\Enums\TwoFactorPolicy;
use App\Models\Setting;
use App\Models\User;
use App\Support\CacheKeys;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Cache;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

/**
 * Helpers for the 2FA tests: TOTP codes, password confirmation, the SPA (stateful) request shape,
 * and the policy setting.
 */
trait InteractsWithTwoFactor
{
    /**
     * A valid TOTP code for `$secret`, `$slice` 30-second steps from now.
     *
     * Fortify rejects a code it has already accepted (replay protection), so a test that needs two
     * accepted codes uses two different slices. Use 0 and +1 only: the server accepts one step each
     * way, and a test that crosses a step boundary between computing and checking still passes.
     */
    protected function totp(int $slice = 0, string $secret = UserFactory::TEST_TOTP_SECRET): string
    {
        $google2fa = app(Google2FA::class);

        return $google2fa->oathTotp($secret, $google2fa->getTimestamp() + $slice);
    }

    /**
     * The user's secret as stored (decrypted), e.g. one Fortify generated in the enable step.
     */
    protected function twoFactorSecretOf(User $user): string
    {
        return Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
    }

    /**
     * The three 2FA columns as stored (raw values, so `assertSame` works: a `Carbon` cast would
     * compare object identity, not the time).
     *
     * @return array<string, mixed>
     */
    protected function twoFactorStateOf(User $user): array
    {
        return array_intersect_key(
            $user->fresh()->getAttributes(),
            array_flip(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']),
        );
    }

    /**
     * The user's recovery codes as stored (decrypted).
     *
     * @return list<string>
     */
    protected function recoveryCodesOf(User $user): array
    {
        return $user->fresh()->recoveryCodes();
    }

    /**
     * The session says the password was confirmed just now (what `POST /user/confirm-password` does),
     * so `password.confirm` routes let the request through.
     */
    protected function withConfirmedPassword(): static
    {
        return $this->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    /**
     * Make API requests look like they come from the SPA, so Sanctum starts the session for them.
     * Needed for API routes that read the session (`password.confirm`); other API tests do not.
     */
    protected function asSpa(): static
    {
        config(['sanctum.stateful' => ['localhost:8200']]);

        return $this->withHeaders(['Referer' => 'http://localhost:8200/']);
    }

    protected function setTwoFactorPolicy(TwoFactorPolicy $policy): void
    {
        Setting::query()->upsert(
            [['key' => 'two_factor_policy', 'value' => $policy->value, 'created_at' => now(), 'updated_at' => now()]],
            ['key'],
            ['value', 'updated_at'],
        );
        Cache::forget(CacheKeys::SETTING_TWO_FACTOR_POLICY);
    }

    /**
     * Forget who is logged in, as a new browser would (the in-memory test session survives between
     * requests otherwise).
     */
    protected function forgetLogin(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }
}
