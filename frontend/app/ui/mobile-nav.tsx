"use client";

import { MenuIcon } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useRef, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import NavBadge from "@/app/ui/nav-badge";
import { ThemeFieldset } from "@/app/ui/theme-choice";
import { Button } from "@/components/ui/button";
import {
  Sheet,
  SheetBody,
  SheetContent,
  SheetFooter,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { RoleTag } from "@/components/ui/tag";
import { isActive, navItemsFor } from "@/lib/navigation";
import { cn } from "@/lib/utils";

const linkBase =
  "focus-ring flex min-h-10 items-center border-l-2 px-4 text-body-compact text-text-primary hover:bg-layer-hover";

/**
 * Menu button + sheet (< lg): same nav items, profile, theme, logout.
 * `pathname` is null in the Suspense fallback: same markup, no active state.
 */
export function MobileNavView({ pathname }: { pathname: string | null }) {
  const { user, logout } = useAuth();
  const [open, setOpen] = useState(false);
  const firstLinkRef = useRef<HTMLAnchorElement>(null);
  // Exact match: /profile/security has its own entry and must not mark „Профил“ as current too.
  const profileActive = pathname === "/profile";
  const securityActive =
    pathname !== null && isActive(pathname, "/profile/security");

  if (!user) {
    return null;
  }

  // The layout is persistent, so the sheet would stay open after navigation.
  const close = () => setOpen(false);

  return (
    <div className="lg:hidden">
      <Sheet open={open} onOpenChange={setOpen}>
        <SheetTrigger asChild>
          <Button
            variant="ghost"
            size="icon"
            aria-label="Меню"
            className="size-12 text-text-on-color hover:bg-layer-hover/10"
          >
            <MenuIcon aria-hidden />
          </Button>
        </SheetTrigger>
        <SheetContent
          side="left"
          // Radix focuses the first *tabbable* element it finds and skips links, so focus used to
          // land on the theme radio at the bottom. Start on the first nav link instead (Carbon audit S1).
          onOpenAutoFocus={(event) => {
            event.preventDefault();
            firstLinkRef.current?.focus();
          }}
        >
          <SheetHeader>
            <SheetTitle>Меню</SheetTitle>
            <span className="text-body-compact text-text-primary">
              {user.name}
            </span>
            <span className="text-helper text-text-secondary">
              {user.email}
            </span>
            <span className="text-helper text-text-secondary">
              ID: {user.id}
            </span>
            <RoleTag role={user.role.value} className="mt-1 self-start">
              {user.role.label}
            </RoleTag>
          </SheetHeader>

          <SheetBody>
            <nav aria-label="Основно меню">
              <ul>
                {navItemsFor(user.role.value).map((item, index) => {
                  const active = pathname !== null && isActive(pathname, item.href);
                  return (
                    <li key={item.href}>
                      <Link
                        ref={index === 0 ? firstLinkRef : undefined}
                        href={item.href}
                        onClick={close}
                        aria-current={active ? "page" : undefined}
                        className={cn(
                          linkBase,
                          active
                            ? "border-shell-active bg-layer-hover"
                            : "border-transparent",
                        )}
                      >
                        {item.label}
                        <NavBadge
                          badge={item.badge}
                          className="bg-interactive text-text-on-color"
                        />
                      </Link>
                    </li>
                  );
                })}
                <li>
                  <Link
                    href="/profile"
                    onClick={close}
                    aria-current={profileActive ? "page" : undefined}
                    className={cn(
                      linkBase,
                      profileActive
                        ? "border-shell-active bg-layer-hover"
                        : "border-transparent",
                    )}
                  >
                    Профил
                  </Link>
                </li>
                <li>
                  <Link
                    href="/profile/security"
                    onClick={close}
                    aria-current={securityActive ? "page" : undefined}
                    className={cn(
                      linkBase,
                      securityActive
                        ? "border-shell-active bg-layer-hover"
                        : "border-transparent",
                    )}
                  >
                    Сигурност
                  </Link>
                </li>
              </ul>
            </nav>

            <ThemeFieldset />

            <SheetFooter>
              <Button
                variant="secondary"
                onClick={() => {
                  close();
                  void logout();
                }}
              >
                Изход
              </Button>
            </SheetFooter>
          </SheetBody>
        </SheetContent>
      </Sheet>
    </div>
  );
}

/** Reads the pathname, so it must render inside <Suspense> (see header.tsx). */
export default function MobileNav() {
  return <MobileNavView pathname={usePathname()} />;
}