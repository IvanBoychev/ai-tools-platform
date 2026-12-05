<?php

namespace App\Enums;

use App\Models\User;

/**
 * Who must use two-factor authentication (`docs/specs/day-4-security.md`, D3). The owner role
 * always needs it: the setting can only widen the rule, never lower it.
 */
enum TwoFactorPolicy: string
{
    case Owner = 'owner';
    case All = 'all';

    /**
     * Must `$user` have a confirmed 2FA under this policy?
     */
    public function requiresFor(User $user): bool
    {
        return $user->isOwner() || $this === self::All;
    }

    /**
     * Human-readable name shown in the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Само собственикът',
            self::All => 'Всички потребители',
        };
    }
}
