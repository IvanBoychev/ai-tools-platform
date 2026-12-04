"use client";

import Link from "next/link";

import { useAuth } from "@/app/auth-provider";
import Clock from "@/app/ui/clock";
import MainNav from "@/app/ui/main-nav";
import MobileNav from "@/app/ui/mobile-nav";
import UserMenu from "@/app/ui/user-menu";

/**
 * App shell top bar (48 px). Logged out or still loading: the platform name
 * only. The fixed height means nothing jumps when the auth state resolves.
 */
export default function Header() {
  const { status } = useAuth();
  const authenticated = status === "authenticated";

  return (
    <header className="h-12 bg-shell text-text-on-color">
      <div className="mx-auto flex h-full w-full max-w-328 items-center justify-between px-4 lg:px-8">
        <div className="flex items-center">
          <MobileNav />
          <Link
            href={authenticated ? "/dashboard" : "/"}
            className="focus-ring flex h-12 items-center text-body-compact font-semibold text-text-on-color lg:pr-8"
          >
            AI Tools
          </Link>
          <MainNav />
        </div>
        <div className="flex items-center gap-4">
          <Clock />
          <UserMenu />
        </div>
      </div>
    </header>
  );
}
