<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ToolStatus;
use App\Http\Controllers\Controller;
use App\Models\Tool;
use App\Support\CacheKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Tool counts by status for the admin badge. Owner only (`role:owner` route group); the cached
 * array is the same for everyone who may read it, and is forgotten after every tool change.
 */
class StatsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        /** @var array<string, int> $counts */
        $counts = Cache::remember(CacheKeys::TOOL_STATUS_COUNTS, CacheKeys::TTL_SECONDS, function (): array {
            $perStatus = Tool::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

            // Every status is present, also when no tool has it.
            return collect(ToolStatus::cases())
                ->mapWithKeys(fn (ToolStatus $status): array => [$status->value => (int) ($perStatus[$status->value] ?? 0)])
                ->all();
        });

        return response()->json(['tools' => $counts]);
    }
}
