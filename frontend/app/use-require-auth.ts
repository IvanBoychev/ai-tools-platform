"use client";

import { useRouter } from "next/navigation";
import { useEffect } from "react";

import { useAuth } from "@/app/auth-provider";

/**
 * Client-side guard for pages that need a logged-in user: sends guests to
 * /login. UX only; the backend is the security boundary.
 */
export function useRequireAuth() {
  const router = useRouter();
  const auth = useAuth();

  useEffect(() => {
    if (auth.status === "guest") {
      router.replace("/login");
    }
  }, [auth.status, router]);

  return auth;
}
