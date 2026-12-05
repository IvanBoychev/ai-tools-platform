<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditAction;
use App\Enums\ToolStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveToolRequest;
use App\Http\Requests\Admin\RejectToolRequest;
use App\Http\Resources\AdminToolResource;
use App\Models\Tool;
use App\Services\AuditLogger;
use App\Services\CacheInvalidator;
use Closure;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The owner's decisions on tools (`docs/specs/day-4-security.md`, D4). Access is the `role:owner`
 * route group plus `ToolPolicy::review`.
 *
 * Allowed: pending → approved/rejected, rejected → approved, approved → rejected (takedown).
 * The same state again is a 422.
 */
class ToolReviewController extends Controller
{
    public function approve(ApproveToolRequest $request, Tool $tool, AuditLogger $audit, CacheInvalidator $cache): AdminToolResource
    {
        return $this->review(
            $tool,
            ToolStatus::Approved,
            $request->validated('updated_at'),
            $audit,
            $cache,
            fn (Tool $locked) => $locked->approveBy($request->user()),
        );
    }

    public function reject(RejectToolRequest $request, Tool $tool, AuditLogger $audit, CacheInvalidator $cache): AdminToolResource
    {
        $reason = $request->validated('reason');

        return $this->review(
            $tool,
            ToolStatus::Rejected,
            $request->validated('updated_at'),
            $audit,
            $cache,
            fn (Tool $locked) => $locked->rejectBy($request->user(), $reason),
            ['reason' => $reason],
        );
    }

    /**
     * The tool is read again with a lock inside the transaction, so two owner tabs cannot both
     * act on the same old state. `updated_at` is left alone: it stays the time of the last change
     * to the tool's content (`reviewed_at` is the review time), which makes it the version of what
     * the owner looked at. If the author edited the tool after that (a pending tool stays pending,
     * so the status does not show it), the review is refused with 409 and nothing is approved unseen.
     * The version is compared to the second: that is what the database stores.
     *
     * @param  string  $seenUpdatedAt  the `updated_at` the owner's screen showed
     * @param  Closure(Tool): void  $apply
     * @param  array<string, mixed>  $extraMetadata
     */
    private function review(Tool $tool, ToolStatus $target, string $seenUpdatedAt, AuditLogger $audit, CacheInvalidator $cache, Closure $apply, array $extraMetadata = []): AdminToolResource
    {
        $reviewed = DB::transaction(function () use ($tool, $target, $seenUpdatedAt, $audit, $cache, $apply, $extraMetadata): Tool {
            $locked = Tool::query()->lockForUpdate()->findOrFail($tool->getKey());
            $old = $locked->status;

            if (Carbon::parse($seenUpdatedAt)->timestamp !== $locked->updated_at?->timestamp) {
                abort(Response::HTTP_CONFLICT, 'Инструментът е променен, откакто го отворихте. Прегледайте го отново.');
            }

            if (! $old->canBeReviewedTo($target)) {
                throw ValidationException::withMessages([
                    'status' => $target === ToolStatus::Approved
                        ? 'Инструментът вече е одобрен.'
                        : 'Инструментът вече е отказан.',
                ]);
            }

            $apply($locked);
            Tool::withoutTimestamps(fn () => $locked->save());

            $audit->log(
                $target === ToolStatus::Approved ? AuditAction::ToolApproved : AuditAction::ToolRejected,
                $locked,
                ['status' => ['old' => $old->value, 'new' => $target->value], ...$extraMetadata],
            );
            $cache->forgetToolCaches();

            return $locked;
        });

        return new AdminToolResource($reviewed->load(['creator', 'reviewer', 'categories']));
    }
}
