"use client";

import { useSyncExternalStore } from "react";

import { api } from "@/lib/api";
import type { AdminStats } from "@/lib/types";

// The number of tools waiting for review, shown next to „Администрация“ and „Чакащи“.
// A tiny store outside React: the desktop nav, the mobile nav and the admin sub-navigation all
// read it, and whoever changes a tool's status updates it. Memory only, owner only.

let count: number | null = null;
const listeners = new Set<() => void>();

function set(next: number | null) {
  if (next !== count) {
    count = next;
    listeners.forEach((listener) => listener());
  }
}

function subscribe(listener: () => void) {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

/** The pending count, or null while unknown (not the owner, not loaded, or the request failed). */
export function usePendingCount(): number | null {
  return useSyncExternalStore(
    subscribe,
    () => count,
    () => null,
  );
}

/**
 * Asks `GET /api/admin/stats` (cached on the server, forgotten after every tool change). Errors
 * are ignored: a missing badge is not worth a message. Call it only for the owner.
 */
export async function refreshPendingCount(): Promise<void> {
  try {
    const stats = await api.get<AdminStats>("/api/admin/stats");
    set(stats.tools.pending);
  } catch {
    // keep the last known number
  }
}

/** Forget the number (logout, or a user who is not the owner). */
export function clearPendingCount(): void {
  set(null);
}
