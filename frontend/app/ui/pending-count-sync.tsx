"use client";

import { usePathname } from "next/navigation";
import { useEffect } from "react";

import { useAuth } from "@/app/auth-provider";
import { clearPendingCount, refreshPendingCount } from "@/lib/pending-count";
import { needsTwoFactorSetup } from "@/lib/two-factor";

/**
 * Renders nothing. Loads the pending count for a logged-in owner (and forgets it for anyone
 * else, e.g. after a logout), so the nav badge is there on every page, and loads it again on every
 * route change: the header stays mounted, so without that the number would only be as fresh as the
 * login. One cheap request per navigation (`GET /api/admin/stats` is cached in Redis and forgotten
 * after every tool change). Pages that change a tool's status refresh it themselves too. An owner
 * who still has to set up 2FA gets no request: the API would answer 403.
 */
export default function PendingCountSync() {
  const { user } = useAuth();
  const pathname = usePathname();
  const userId = user?.id ?? null;
  const isOwner = user?.role.value === "owner";
  const locked = user !== null && needsTwoFactorSetup(user);

  useEffect(() => {
    if (userId !== null && isOwner && !locked) {
      void refreshPendingCount();
    } else {
      clearPendingCount();
    }
    // `pathname` is not read inside: it is a trigger, a new route means a new look at the number.
  }, [userId, isOwner, locked, pathname]);

  return null;
}
