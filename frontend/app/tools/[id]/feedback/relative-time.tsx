"use client";

import { useSyncExternalStore } from "react";

import { formatDate, formatDateTime } from "@/lib/format";
import { relativeTime } from "@/lib/feedback";

// "Now" for every <RelativeTime> on the page: one shared timer, rounded to 30 s, so a row that says
// „преди 5 мин.“ moves on by itself and all rows change in the same render.
const TICK_MS = 30_000;
const listeners = new Set<() => void>();
let timer: ReturnType<typeof setInterval> | null = null;

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  timer ??= setInterval(() => {
    for (const notify of listeners) {
      notify();
    }
  }, TICK_MS);
  return () => {
    listeners.delete(listener);
    if (listeners.size === 0 && timer !== null) {
      clearInterval(timer);
      timer = null;
    }
  };
}

// A number that stays the same inside one 30 s window (`useSyncExternalStore` needs a stable snapshot).
const getSnapshot = () => Math.floor(Date.now() / TICK_MS) * TICK_MS;
// On the server, and while the browser hydrates, there is no "now": the text is the absolute date,
// which does not depend on the clock. The relative text appears right after hydration. So the server
// HTML and the first client render are the same, and no hydration mismatch is possible.
const getServerSnapshot = () => null;

/**
 * `<time datetime>` with the relative text („преди 5 мин.“) and the exact moment in `title`. The comment
 * list is only rendered after the browser fetched it, but this component does not rely on that.
 */
export default function RelativeTime({ value }: { value: string }) {
  const now = useSyncExternalStore(subscribe, getSnapshot, getServerSnapshot);

  return (
    <time
      dateTime={value}
      title={formatDateTime(value)}
      // The `title` and the date use the viewer's time zone and locale: they may differ from a server render.
      suppressHydrationWarning
    >
      {now === null ? formatDate(value) : relativeTime(value, now)}
    </time>
  );
}
