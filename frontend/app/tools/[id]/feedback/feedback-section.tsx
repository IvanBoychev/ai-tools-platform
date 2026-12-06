"use client";

import { useId } from "react";

import type { Tool } from "@/lib/types";

import CommentsPanel from "./comments-panel";
import RatingPanel from "./rating-panel";

/**
 * Ratings and comments exist for APPROVED tools only. The API sends `rating: null` for any tool that is
 * not approved (D3) and `status` only to the author and the owner, so both are checked: a pending or
 * rejected tool shows no section and sends no request to /comments (it would be a 422).
 */
export function isFeedbackOpen(tool: Tool): boolean {
  return (
    tool.rating !== null &&
    (tool.status === undefined || tool.status.value === "approved")
  );
}

/**
 * „Оценки и коментари“ on the tool page. Mount it with `key={tool.id}`: moving from one tool to
 * another starts clean (drafts, errors, the open edit).
 */
export default function FeedbackSection({
  tool,
  viewerId,
}: {
  tool: Tool;
  viewerId: number;
}) {
  const headingId = useId();
  if (tool.rating === null) {
    return null;
  }
  const { average, count, mine } = tool.rating;

  return (
    <section
      aria-labelledby={headingId}
      data-testid="feedback-section"
      className="flex max-w-[70ch] flex-col gap-6"
    >
      <h2 id={headingId} className="text-heading-02 text-text-primary">
        Оценки и коментари
      </h2>
      {/* New numbers from the server (a reload of the tool) start the panel again. */}
      <RatingPanel
        key={`${average}:${count}:${mine}`}
        toolId={tool.id}
        initial={tool.rating}
        isAuthor={tool.creator?.id === viewerId}
      />
      <CommentsPanel toolId={tool.id} viewerId={viewerId} />
    </section>
  );
}
