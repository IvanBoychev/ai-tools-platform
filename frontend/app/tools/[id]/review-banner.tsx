"use client";

import { CheckIcon, ClockIcon, XIcon, type LucideIcon } from "lucide-react";
import Link from "next/link";

import {
  ReviewButtons,
  type ToolReview,
} from "@/app/admin/review-actions";
import type { Tool, ToolStatusValue } from "@/lib/types";
import { cn } from "@/lib/utils";

// Full class names so Tailwind can see them. The stripe is the status text colour (contrast on `layer` is in globals.css).
const STRIPE: Record<ToolStatusValue, string> = {
  pending: "border-status-pending-text",
  approved: "border-status-approved-text",
  rejected: "border-status-rejected-text",
};
const ICON_COLOR: Record<ToolStatusValue, string> = {
  pending: "text-status-pending-text",
  approved: "text-status-approved-text",
  rejected: "text-status-rejected-text",
};
const ICON: Record<ToolStatusValue, LucideIcon> = {
  pending: ClockIcon,
  approved: CheckIcon,
  rejected: XIcon,
};

/**
 * The review state of a tool, for the people who can see it (the API sends `status` only to the
 * author and the owner):
 * - pending / rejected: a banner, with the rejection reason; the author is told that editing sends
 *   the tool for review again (D4: only a non-owner's edit does), with a link to the edit page;
 * - approved: nothing for the author; the owner gets a short panel so a takedown stays reachable;
 * - whoever `can.review` (the owner) also gets „Одобри“ / „Откажи“ here (the buttons fit the status).
 *   The flag is UX only: the API refuses everyone else.
 *
 * The copy depends on who reads it: the author is „ти“, the owner reading someone else's tool is not.
 */
export default function ReviewBanner({
  tool,
  viewerId,
  canReview,
  review,
}: {
  tool: Tool;
  viewerId: number;
  canReview: boolean;
  review: ToolReview;
}) {
  const status = tool.status;
  if (!status) {
    return null;
  }
  const value = status.value;
  if (value === "approved" && !canReview) {
    return null;
  }

  const viewerIsAuthor = tool.creator?.id === viewerId;
  const Icon = ICON[value];

  let message: string;
  if (value === "pending") {
    message = viewerIsAuthor
      ? "Чака одобрение – вижда се само от теб и администратора."
      : "Чака одобрение – видим е само за автора и администратора.";
  } else if (value === "rejected") {
    message = viewerIsAuthor
      ? "Отказан – вижда се само от теб и администратора."
      : "Отказан – видим е само за автора и администратора.";
  } else {
    message = "Одобрен – видим е за всички.";
  }

  // An owner's own edits keep the status, so the „sent for review again“ hint is for other authors only.
  // (Only the owner can review today, so "can review" stands for "is the owner" here.)
  const showEditHint =
    value === "rejected" && viewerIsAuthor && !canReview && tool.can.update;

  return (
    <section
      aria-label="Статус на одобрение"
      data-status={value}
      className={cn("flex flex-col gap-3 border-l-4 bg-layer p-4", STRIPE[value])}
    >
      <p className="flex items-start gap-2 text-body-compact text-text-primary">
        <Icon aria-hidden className={cn("mt-px size-4 shrink-0", ICON_COLOR[value])} />
        <span>{message}</span>
      </p>

      {value === "rejected" && tool.rejection_reason && (
        <p className="text-body-compact text-text-primary">
          <span className="font-semibold">Причина:</span> {tool.rejection_reason}
        </p>
      )}

      {showEditHint && (
        <p className="text-body-compact text-text-secondary">
          Ако редактираш инструмента, той ще бъде изпратен за одобрение отново.{" "}
          <Link
            href={`/tools/${tool.id}/edit`}
            className="focus-ring text-link underline underline-offset-2"
          >
            Редактирай инструмента
          </Link>
        </p>
      )}

      {canReview && (
        <ReviewButtons
          tool={{
            id: tool.id,
            name: tool.name,
            updated_at: tool.updated_at,
            status: value,
          }}
          review={review}
        />
      )}
    </section>
  );
}
