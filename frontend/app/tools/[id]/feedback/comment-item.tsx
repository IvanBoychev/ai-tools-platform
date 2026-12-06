import type { ToolComment } from "@/lib/types";

import RelativeTime from "./relative-time";

/** Shown instead of the name once the author's account is removed (`author: null`). */
export const DELETED_AUTHOR = "Изтрит потребител";

/**
 * One comment as a list row. **Everything the users wrote (the text and the name) is rendered as a text
 * node**: React escapes it. Never `dangerouslySetInnerHTML` and never the Markdown renderer used for a tool's
 * `usage` / `examples`: a comment is plain text (decisions, Stage 4a). Line breaks come from CSS
 * (`white-space: pre-line`); `unicode-bidi: isolate` (+ `dir="auto"`) keeps a bidi override character in a
 * comment from reordering the page around it.
 */
export default function CommentItem({ comment }: { comment: ToolComment }) {
  return (
    <li
      id={`comment-${comment.id}`}
      // Focus target when "Покажи още" disappears (the new rows take over the focus).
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
      <p
        dir="auto"
        data-testid="comment-body"
        className="text-body-compact break-words whitespace-pre-line text-text-primary [overflow-wrap:anywhere] [unicode-bidi:isolate]"
      >
        {comment.body}
      </p>
    </li>
  );
}
