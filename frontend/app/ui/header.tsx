"use client";

import Link from "next/link";
import { Suspense } from "react";

import { useAuth } from "@/app/auth-provider";
import Clock from "@/app/ui/clock";
import MainNav, { MainNavView } from "@/app/ui/main-nav";
import MobileNav, { MobileNavView } from "@/app/ui/mobile-nav";
import PendingCountSync from "@/app/ui/pending-count-sync";
import UserMenu from "@/app/ui/user-menu";

/**
 * App shell top bar (48 px). Logged out or still loading: the platform name
 * only. The fixed height means nothing jumps when the auth state resolves.
 */
export default function Header() {
  const { status } = useAuth();
  const authenticated = status === "authenticated";

  return (
    // `--focus` is re-pointed for everything inside the top bar: `focus-ring` draws
    // `outline: 2px solid var(--focus)`, resolved on each element, so the brand link, the nav
    // links, the user-menu trigger and the mobile menu button get a white ring on the dark shell.
    // The user menu and the sheet are portalled out of <header> and keep the normal ring.
    <header className="h-12 bg-shell text-text-on-color [--focus:var(--focus-on-shell)]">
      {/* It reads usePathname() (to refresh the badge on every route change), which needs Suspense under cacheComponents; it renders nothing, so there is no fallback. */}
      <Suspense fallback={null}>
        <PendingCountSync />
      </Suspense>
      <div className="mx-auto flex h-full w-full max-w-328 items-center justify-between px-4 lg:px-8">
        <div className="flex items-center">
          {/* usePathname() needs Suspense under cacheComponents; the fallback is the same markup without the active state, so nothing shifts. */}
          <Suspense fallback={<MobileNavView pathname={null} />}>
            <MobileNav />
          </Suspense>
          <Link
            href={authenticated ? "/dashboard" : "/login"}
            className="focus-ring flex h-12 items-center text-body-compact font-semibold text-text-on-color lg:pr-8"
          >
            AI инструменти
          </Link>
          <Suspense fallback={<MainNavView pathname={null} />}>
            <MainNav />
          </Suspense>
        </div>
        <div className="flex items-center gap-4">
          <Clock />
          <UserMenu />
        </div>
      </div>
    </header>
  );
}
