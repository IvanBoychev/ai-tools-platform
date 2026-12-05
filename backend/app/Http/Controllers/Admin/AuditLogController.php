<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AuditLogIndexRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

/**
 * Read-only view of the audit log for the owner (`role:owner` route group). Newest first.
 */
class AuditLogController extends Controller
{
    private const PER_PAGE = 25;

    public function __invoke(AuditLogIndexRequest $request): AnonymousResourceCollection
    {
        $action = $request->validated('action');
        $user = $request->validated('user');
        $from = $request->validated('from');
        $to = $request->validated('to');

        $logs = AuditLog::query()
            ->with('user')
            // The prefix is matched against the known actions here, not with `LIKE`: `_` in
            // `two_factor` would be a wildcard there, and nothing needs escaping this way.
            ->when($action !== null, fn ($query) => $query->whereIn('action', $this->actionsStartingWith($action)))
            ->when($user !== null, fn ($query) => $query->where('user_id', $user))
            // Both days are inclusive: `from` starts at 00:00, `to` ends before the next day.
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($to !== null, fn ($query) => $query->where('created_at', '<=', Carbon::parse($to)->endOfDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id') // stable order when timestamps are equal
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return AuditLogResource::collection($logs);
    }

    /**
     * `auth.` → every `auth.*` action; `tool.approved` → just that one. Unknown prefix → none.
     *
     * @return list<string>
     */
    private function actionsStartingWith(string $prefix): array
    {
        return collect(AuditAction::cases())
            ->filter(fn (AuditAction $action): bool => str_starts_with($action->value, $prefix))
            ->map(fn (AuditAction $action): string => $action->value)
            ->values()
            ->all();
    }
}
