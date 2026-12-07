<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ToolStatus;
use App\Models\Tool;
use Illuminate\Validation\ValidationException;

/**
 * Ratings and comments exist only for approved tools (Day 5, D3 and D4). The route binding already
 * made a hidden tool a 404 and the policy a 403; a tool the caller CAN see but that is not approved
 * (its author, the owner) is a 422 on `tool`, answered before the body is validated.
 *
 * Works for `{tool}` routes and for `{comment}` routes (the comment's tool).
 *
 * Not used by the two DELETE routes: taking your own content back, or moderating, stays possible.
 */
trait RequiresApprovedTool
{
    protected function prepareForValidation(): void
    {
        $tool = $this->route('tool') ?? $this->route('comment')?->tool;

        if ($tool instanceof Tool && $tool->status !== ToolStatus::Approved) {
            throw ValidationException::withMessages(['tool' => [trans('validation.tool_not_approved')]]);
        }
    }
}
