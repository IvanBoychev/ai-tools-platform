<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\TwoFactorPolicy;
use App\Models\Setting;
use App\Models\User;
use App\Support\CacheKeys;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * System settings (`settings` table, `docs/specs/day-4-security.md`, D3 and D8).
 *
 * The 2FA policy is read on every authenticated request of a non-owner, so it goes through the
 * cache as a plain string (never a model). A missing row means the default (`owner`); a stored
 * value this code does not know is read as the **strictest** policy (`all`), never the laxest.
 */
class Settings
{
    private const TWO_FACTOR_POLICY = 'two_factor_policy';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CacheInvalidator $cache,
    ) {}

    public function twoFactorPolicy(): TwoFactorPolicy
    {
        $value = Cache::remember(
            CacheKeys::SETTING_TWO_FACTOR_POLICY,
            CacheKeys::TTL_SECONDS,
            fn (): string => Setting::query()->find(self::TWO_FACTOR_POLICY)?->value ?? TwoFactorPolicy::Owner->value,
        );

        return TwoFactorPolicy::tryFrom((string) $value) ?? TwoFactorPolicy::All;
    }

    /**
     * Must `$user` have a confirmed 2FA? The owner role always must, without reading the setting.
     */
    public function requiresTwoFactor(User $user): bool
    {
        return $user->isOwner() || $this->twoFactorPolicy()->requiresFor($user);
    }

    /**
     * Change the policy. Returns false (and writes nothing, no audit row) when it is already set.
     * Runs in one transaction with its audit row; the cache key is forgotten after the commit.
     */
    public function updateTwoFactorPolicy(TwoFactorPolicy $new): bool
    {
        return DB::transaction(function () use ($new): bool {
            $row = Setting::query()->lockForUpdate()->find(self::TWO_FACTOR_POLICY);
            $old = $row === null
                ? TwoFactorPolicy::Owner
                : (TwoFactorPolicy::tryFrom($row->value) ?? TwoFactorPolicy::All);

            if ($old === $new) {
                return false;
            }

            Setting::query()->upsert(
                [['key' => self::TWO_FACTOR_POLICY, 'value' => $new->value, 'created_at' => now(), 'updated_at' => now()]],
                ['key'],
                ['value', 'updated_at'],
            );

            $this->audit->log(AuditAction::SettingsUpdated, null, [
                'key' => self::TWO_FACTOR_POLICY,
                'old' => $old->value,
                'new' => $new->value,
            ]);
            $this->cache->forgetSettingCaches();

            return true;
        });
    }
}
