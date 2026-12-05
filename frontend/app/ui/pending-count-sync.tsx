"use client";

import { useEffect } from "react";

import { useAuth } from "@/app/auth-provider";
import { clearPendingCount, refreshPendingCount } from "@/lib/pending-count";
import { needsTwoFactorSetup } from "@/lib/two-factor";

/**
 * Renders nothing. Loads the pending count once for a logged-in owner (and forgets it for anyone
 * else, e.g. after a logout), so the nav badge is there on every page. Pages that change a tool's
 * status refresh it themselves. An owner who still has to set up 2FA gets no request: the API
 * would answer 403.
 */
export default function PendingCountSync() {
  const { user } = useAuth();
  const userId = user?.id ?? null;
  const isOwner = user?.role.value === "owner";
  const locked = user !== null && needsTwoFactorSetup(user);

  useEffect(() => {
    if (userId !== null && isOwner && !locked) {
      void refreshPendingCount();
    } else {
      clearPendingCount();
    }
  }, [userId, isOwner, locked]);

  return null;
}
