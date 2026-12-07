"use client";

import { useRouter } from "next/navigation";
import { useEffect } from "react";

import { useAuth } from "@/app/auth-provider";
import { homeFor } from "@/lib/two-factor";

import { Loading } from "./tools/status-views";

/**
 * `/` has no content of its own: a guest goes to /login, a logged-in user to their home
 * (/dashboard, or the 2FA setup when it is required). Who is logged in is known only to the client
 * (`AuthProvider`), so this is a client redirect; the page renders just the loading line until it
 * happens, so no landing page can flash. UX only; the backend is the security boundary.
 */
export default function Home() {
  const router = useRouter();
  const { status, user } = useAuth();

  useEffect(() => {
    if (status === "guest") {
      router.replace("/login");
    } else if (status === "authenticated" && user) {
      router.replace(homeFor(user));
    }
  }, [status, user, router]);

  return <Loading />;
}
