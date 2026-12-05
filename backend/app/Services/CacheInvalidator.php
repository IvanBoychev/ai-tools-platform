<?php

namespace App\Services;

use App\Support\CacheKeys;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Forgets cache keys after a change (`docs/specs/day-4-security.md`, D8).
 *
 * Call it inside the transaction that makes the change: the keys are forgotten only after
 * the commit (`DB::afterCommit`), so a rolled-back change forgets nothing, and a reader cannot
 * re-cache the old data between the forget and the commit. Outside a transaction it forgets at once.
 * Explicit calls are used instead of model events because seeders run `WithoutModelEvents` and
 * pivot syncs (tool ↔ category) fire no model events.
 */
class CacheInvalidator
{
    /** A tool was created, changed, deleted or reviewed: category counts and status counts change. */
    public function forgetToolCaches(): void
    {
        $this->forgetAfterCommit(CacheKeys::CATEGORIES_WITH_COUNTS, CacheKeys::TOOL_STATUS_COUNTS);
    }

    /** A category was created, renamed or deleted. */
    public function forgetCategoryCaches(): void
    {
        $this->forgetAfterCommit(CacheKeys::CATEGORIES_WITH_COUNTS);
    }

    /** The 2FA policy setting changed. */
    public function forgetSettingCaches(): void
    {
        $this->forgetAfterCommit(CacheKeys::SETTING_TWO_FACTOR_POLICY);
    }

    private function forgetAfterCommit(string ...$keys): void
    {
        DB::afterCommit(function () use ($keys): void {
            foreach ($keys as $key) {
                Cache::forget($key);
            }
        });
    }
}
