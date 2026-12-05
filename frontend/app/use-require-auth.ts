"use client";

import { useRouter } from "next/navigation";
import { useEffect } from "react";

import { useAuth } from "@/app/auth-provider";
import { needsTwoFactorSetup, TWO_FACTOR_SETUP_URL } from "@/lib/two-factor";

/**
 * Client-side guard for pages that need a logged-in user: sends guests to
 * /login, and a user who must set up 2FA first to the setup page. UX only; the
 * backend is the security boundary (it answers 403 `two_factor_required`).
 *
 * While that redirect is on its way the returned `status` is "loading", so pages
 * (which fetch only when `status === "authenticated"`) do not fire requests the
 * API would refuse. The security page itself passes `allowTwoFactorSetup`.
 */
export function useRequireAuth({
  allowTwoFactorSetup = false,
}: { allowTwoFactorSetup?: boolean } = {}) {
  const router = useRouter();
  const auth = useAuth();

  const locked =
    !allowTwoFactorSetup &&
    auth.status === "authenticated" &&
    auth.user !== null &&
    needsTwoFactorSetup(auth.user);

  useEffect(() => {
    if (auth.status === "guest") {
      router.replace("/login");
    } else if (locked) {
      router.replace(TWO_FACTOR_SETUP_URL);
    }
  }, [auth.status, locked, router]);

  return locked ? { ...auth, status: "loading" as const } : auth;
}
