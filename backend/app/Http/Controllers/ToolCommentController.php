<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\StoreToolCommentRequest;
use App\Http\Requests\ToolCommentIndexRequest;
use App\Http\Requests\UpdateToolCommentRequest;
use App\Http\Resources\ToolCommentResource;
use App\Models\Tool;
use App\Models\ToolComment;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Comments on a tool (Day 5, D4). Authorization: `ToolPolicy` (`view`, `comment`) for the tool routes and
 * `ToolCommentPolicy` for the comment routes, applied by `can` in routes/api.php. `{comment}` only resolves
 * through a tool the caller can see (`AppServiceProvider`). "Approved only" is `RequiresApprovedTool`.
 */
class ToolCommentController extends Controller
{
    private const PER_PAGE = 20;

    /**
     * Newest first, 20 per page.
     */
    public function index(ToolCommentIndexRequest $request, Tool $tool): AnonymousResourceCollection
    {
        $comments = $tool->comments()
            ->chaperone('tool') // the policy behind `can` reads `$comment->tool`: no query per comment
            ->with('author')
            ->latest()
            ->orderByDesc('id') // stable order when timestamps are equal
            ->paginate(self::PER_PAGE);

        return ToolCommentResource::collection($comments);
    }

    /**
     * The author is the caller and the tool is the route's: `user_id`, `tool_id` and the dates in the
     * request body are never read (only `body` is validated and fillable).
     */
    public function store(StoreToolCommentRequest $request, Tool $tool): JsonResponse
    {
        $comment = new ToolComment($request->validated());
        $comment->tool()->associate($tool);
        $comment->author()->associate($request->user());
        $comment->save();

        return (new ToolCommentResource($comment))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Only the author (policy). `edited_at` is set only when the text really changed, so saving the same
     * text again does not mark the comment as edited and writes nothing.
     */
    public function update(UpdateToolCommentRequest $request, ToolComment $comment): ToolCommentResource
    {
        $comment->fill($request->validated());

        if ($comment->isDirty('body')) {
            $comment->edited_at = now();
        }

        $comment->save();

        return new ToolCommentResource($comment->load('author'));
    }

    /**
     * Hard delete. The author deletes their own comment unaudited; anyone else who got past the policy is the
     * owner moderating, and that is audited in the same transaction: ids only, never the text. The subject is
     * the tool (a comment has no name, and its row is about to go).
     */
    public function destroy(Request $request, ToolComment $comment, AuditLogger $audit): Response
    {
        DB::transaction(function () use ($request, $comment, $audit): void {
            if (! $comment->isWrittenBy($request->user())) {
                $audit->log(AuditAction::CommentDeletedByOwner, $comment->tool, [
                    'comment_id' => $comment->getKey(),
                    'author_id' => $comment->user_id,
                ]);
            }

            $comment->delete();
        });

        return response()->noContent();
    }
}
