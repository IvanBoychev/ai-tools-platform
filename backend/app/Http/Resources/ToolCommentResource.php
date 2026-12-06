<?php

namespace App\Http\Resources;

use App\Models\ToolComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One comment (Day 5, D4). Expects `author` to be eager-loaded. `body` is plain text exactly as stored:
 * the frontend must render it as text, never as HTML or Markdown.
 *
 * `can` comes from `ToolCommentPolicy` for the current user (UX hint; the API decides). `author` is
 * `null` once that user is removed.
 *
 * @mixin ToolComment
 */
class ToolCommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->author === null ? null : [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'edited' => $this->isEdited(),
            'can' => [
                'update' => $user?->can('update', $this->resource) ?? false,
                'delete' => $user?->can('delete', $this->resource) ?? false,
            ],
        ];
    }
}
