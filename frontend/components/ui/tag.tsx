import { CheckIcon, ClockIcon, XIcon, type LucideIcon } from "lucide-react";
import * as React from "react";

import { cn } from "@/lib/utils";
import type { RoleValue, ToolStatusValue } from "@/lib/types";

/** Pill, 24 px high. The label is always shown (never colour alone). */
const tagBase =
  "inline-flex h-6 shrink-0 items-center rounded-full px-2 text-helper whitespace-nowrap";

/** Content tag (tool tags): neutral, visibly different from role tags. */
function Tag({ className, ...props }: React.ComponentProps<"span">) {
  return (
    <span
      data-slot="tag"
      className={cn(tagBase, "bg-layer-2 text-text-primary", className)}
      {...props}
    />
  );
}

// Full class names so Tailwind can see them (no string building).
const roleClass: Record<RoleValue, string> = {
  owner: "bg-tag-owner-bg text-tag-owner-text",
  backend: "bg-tag-backend-bg text-tag-backend-text",
  frontend: "bg-tag-frontend-bg text-tag-frontend-text",
  pm: "bg-tag-pm-bg text-tag-pm-text",
  qa: "bg-tag-qa-bg text-tag-qa-text",
  designer: "bg-tag-designer-bg text-tag-designer-text",
};

/** Role tag: `children` is the role label from the API (e.g. „Фронтенд“). */
function RoleTag({
  role,
  className,
  ...props
}: React.ComponentProps<"span"> & { role: RoleValue }) {
  return (
    <span
      data-slot="role-tag"
      data-role={role}
      className={cn(tagBase, roleClass[role], className)}
      {...props}
    />
  );
}

const statusClass: Record<ToolStatusValue, string> = {
  pending: "bg-status-pending-bg text-status-pending-text",
  approved: "bg-status-approved-bg text-status-approved-text",
  rejected: "bg-status-rejected-bg text-status-rejected-text",
};

const statusIcon: Record<ToolStatusValue, LucideIcon> = {
  pending: ClockIcon,
  approved: CheckIcon,
  rejected: XIcon,
};

/**
 * Review status tag: an icon and the label from the API, never colour alone
 * (`children` is e.g. „Чака одобрение“).
 */
function StatusTag({
  status,
  className,
  children,
  ...props
}: React.ComponentProps<"span"> & { status: ToolStatusValue }) {
  const Icon = statusIcon[status];
  return (
    <span
      data-slot="status-tag"
      data-status={status}
      className={cn(tagBase, "gap-1", statusClass[status], className)}
      {...props}
    >
      <Icon aria-hidden className="size-3" />
      {children}
    </span>
  );
}

export { RoleTag, StatusTag, Tag };
