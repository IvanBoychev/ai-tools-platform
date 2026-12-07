"use client";

import { useEffect, useRef } from "react";

import { Button } from "@/components/ui/button";
import type { ToolComment } from "@/lib/types";

import CommentEditor from "./comment-editor";
import DeleteComment from "./delete-comment";
import RelativeTime from "./relative-time";

/** Shown instead of the name once the author's account is removed (`author: null`). */
export const DELETED_AUTHOR = "Изтрит потребител";

/**
 * One comment as a list row. **Everything the users wrote (the text and the name) is rendered as a text
 * node**: React escapes it. Never `dangerouslySetInnerHTML` and never the Markdown renderer used for a tool's
 * `usage` / `examples`: a comment is plain text (decisions, Stage 4a). Line breaks come from CSS
 * (`white-space: pre-line`); `unicode-bidi: isolate` (+ `dir="auto"`) keeps a bidi override character in a
 * comment from reordering the page around it.
 *
 * The buttons follow the API's own flags (`can.update`: the author only; `can.delete`: the author or the
 * owner). The row does not know the roles: the owner simply gets `can.delete` on every comment.
 */
export default function CommentItem({
  comment,
  viewerId,
  editing,
  onStartEdit,
  onStopEdit,
  onUpdated,
  onDeleted,
  onGone,
}: {
  comment: ToolComment;
  viewerId: number;
  editing: boolean;
  onStartEdit: () => void;
  onStopEdit: () => void;
  onUpdated: (comment: ToolComment) => void;
  onDeleted: () => void;
  onGone: () => void;
}) {
  const authorName = comment.author?.name ?? DELETED_AUTHOR;
  const editButton = useRef<HTMLButtonElement>(null);
  const wasEditing = useRef(false);

  // When the editor goes away (saved or cancelled) the focus returns to the button that opened it.
  useEffect(() => {
    if (wasEditing.current && !editing) {
      editButton.current?.focus();
    }
    wasEditing.current = editing;
  }, [editing]);

  return (
    <li
      id={`comment-${comment.id}`}
      // Focus target when „Покажи още“ disappears (the new rows take over the focus).
      tabIndex={-1}
      data-testid="comment"
      className="focus-ring flex flex-col gap-1 border-b border-border-subtle py-4"
    >
      <div className="flex flex-wrap items-baseline gap-x-2 text-helper text-text-secondary">
        <span className="text-body-compact font-semibold text-text-primary">
          {comment.author ? <bdi>{comment.author.name}</bdi> : DELETED_AUTHOR}
        </span>
        <RelativeTime value={comment.created_at} />
        {comment.edited && <span>(редактиран)</span>}
      </div>

      {editing ? (
        <CommentEditor
          comment={comment}
          onSaved={(saved) => {
            onUpdated(saved);
            onStopEdit();
          }}
          onCancel={onStopEdit}
          onGone={onGone}
        />
      ) : (
        <>
          <p
            dir="auto"
            data-testid="comment-body"
            className="text-body-compact break-words whitespace-pre-line text-text-primary [overflow-wrap:anywhere] [unicode-bidi:isolate]"
          >
            {comment.body}
          </p>
          {(comment.can.update || comment.can.delete) && (
            <div className="-ml-4 flex flex-wrap gap-2 pt-1">
              {comment.can.update && (
                <Button
                  ref={editButton}
                  variant="ghost"
                  aria-label={`Редактирай коментара от ${authorName}`}
                  onClick={onStartEdit}
                >
                  Редактирай
                </Button>
              )}
              {comment.can.delete && (
                <DeleteComment
                  comment={comment}
                  authorName={authorName}
                  moderation={comment.author?.id !== viewerId}
                  onDeleted={onDeleted}
                  onGone={onGone}
                />
              )}
            </div>
          )}
        </>
      )}
    </li>
  );
}
