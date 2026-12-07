<?php

namespace App\Http\Controllers;

use App\Enums\ToolStatus;
use App\Http\Requests\RateToolRequest;
use App\Http\Resources\RatingSummaryResource;
use App\Models\Tool;
use App\Models\ToolRating;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The caller's own rating of a tool (Day 5, D3). Authorization is `ToolPolicy::rate` (route `can`: not the
 * author, tool visible); "approved only" is `RequiresApprovedTool` on the request. Ratings are not audited
 * and not cached. Both actions answer the tool's updated `{ average, count, mine }`.
 */
class ToolRatingController extends Controller
{
    /**
     * Set or change the rating. An upsert, not read-then-write: two parallel requests of one user cannot
     * hit the unique index and end in a 500. The rater always comes from the session.
     */
    public function update(RateToolRequest $request, Tool $tool): RatingSummaryResource
    {
        $user = $request->user();

        ToolRating::query()->upsert(
            [['tool_id' => $tool->getKey(), 'user_id' => $user->getKey(), 'rating' => $request->validated('rating')]],
            ['tool_id', 'user_id'],
            ['rating'], // `updated_at` is added by Eloquent's upsert
        );

        return new RatingSummaryResource($tool->loadRatingSummaryFor($user));
    }

    /**
     * Remove the caller's rating. Idempotent: no rating is not an error. Allowed on a tool that is not
     * approved (only the owner can get here, the author is refused by the policy): taking something back is
     * never blocked. But the numbers of such a tool are "kept, not shown" (D3), so the answer is `null`, the
     * same as `rating` in the tool resource (security review of Stage 4a, L1).
     */
    public function destroy(Request $request, Tool $tool): RatingSummaryResource|Response
    {
        $user = $request->user();

        ToolRating::query()->whereBelongsTo($tool)->where('user_id', $user->getKey())->delete();

        if ($tool->status !== ToolStatus::Approved) {
            // A literal `null` body: `response()->json(null)` would send `{}` (Symfony turns null into an empty object).
            return response('null', 200, ['Content-Type' => 'application/json']);
        }

        return new RatingSummaryResource($tool->loadRatingSummaryFor($user));
    }
}
