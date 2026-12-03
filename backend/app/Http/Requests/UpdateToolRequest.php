<?php

namespace App\Http\Requests;

use App\Models\Tool;

/**
 * Same fields as creating a tool; the unique-name check ignores the tool being updated.
 * Sent as `POST /api/tools/{tool}` with `_method=PUT`.
 */
class UpdateToolRequest extends StoreToolRequest
{
    protected function ignoreToolId(): ?int
    {
        $tool = $this->route('tool');

        return $tool instanceof Tool ? $tool->id : null;
    }
}
