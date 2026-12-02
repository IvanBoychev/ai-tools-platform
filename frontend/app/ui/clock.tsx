"use client";

import { useSyncExternalStore } from "react";

const formatter = new Intl.DateTimeFormat("bg-BG", {
  dateStyle: "medium",
  timeStyle: "medium",
});

function subscribe(onTick: () => void): () => void {
  const timer = setInterval(onTick, 1000);
  return () => clearInterval(timer);
}

// The snapshot is the current second, so it is stable between reads within
// the same second and React only re-renders when the second changes.
function getSnapshot(): number {
  return Math.floor(Date.now() / 1000);
}

// On the server (and during hydration) there is no time yet: avoids a hydration mismatch.
function getServerSnapshot(): null {
  return null;
}

export default function Clock() {
  const seconds = useSyncExternalStore(
    subscribe,
    getSnapshot,
    getServerSnapshot,
  );

  return (
    <time
      className="hidden min-w-44 text-right text-sm tabular-nums text-zinc-500 sm:inline-block dark:text-zinc-400"
      suppressHydrationWarning
    >
      {seconds === null ? "" : formatter.format(new Date(seconds * 1000))}
    </time>
  );
}
