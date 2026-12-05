<?php

namespace App\Support;

/**
 * Redis cache keys (`docs/specs/day-4-security.md`, D8). Plain keys, no tags.
 *
 * Only data that is the same for every user may live in these keys, and only plain arrays
 * (`config/cache.php` has `serializable_classes => false`, so models and resources cannot be cached).
 */
final class CacheKeys
{
    /** Categories with their approved-tool counts (`GET /api/categories`). */
    public const CATEGORIES_WITH_COUNTS = 'categories:with-counts';

    /** Tool counts per status (`GET /api/admin/stats`, owner only). */
    public const TOOL_STATUS_COUNTS = 'tools:status-counts';

    /** The 2FA policy as a plain string (`owner` | `all`), read on every authenticated request. */
    public const SETTING_TWO_FACTOR_POLICY = 'settings:two_factor_policy';

    /** One hour: a safety net, the keys are also forgotten explicitly on every change. */
    public const TTL_SECONDS = 3600;

    private function __construct() {}
}
