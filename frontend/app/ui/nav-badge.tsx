"use client";

import type { NavItem } from "@/lib/navigation";
import { usePendingCount } from "@/lib/pending-count";
import { cn } from "@/lib/utils";

/**
 * The number next to a nav label (today: tools waiting for review). The digits are hidden from
 * screen readers and replaced by a sentence, so the link reads „Администрация, чакащи: 3“.
 * Nothing is shown for 0 or while the number is unknown. `className` sets the colours: the badge
 * sits on the dark top bar in one nav and on the sheet's layer in the other.
 */
export default function NavBadge({
  badge,
  className,
}: {
  badge: NavItem["badge"];
  className?: string;
}) {
  const pending = usePendingCount();

  if (badge !== "pending-tools" || pending === null || pending === 0) {
    return null;
  }

  return (
    <>
      <span
        aria-hidden
        data-testid="nav-pending-count"
        className={cn(
          "ml-2 inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-helper font-semibold",
          className,
        )}
      >
        {pending}
      </span>
      <span className="sr-only">, чакащи: {pending}</span>
    </>
  );
}
