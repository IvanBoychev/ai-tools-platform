"use client";

import { MenuIcon } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { ThemeFieldset } from "@/app/ui/theme-choice";
import { Button } from "@/components/ui/button";
import {
  Sheet,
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

/** Menu button + sheet (< lg): same nav items, profile, theme, logout. */
export default function MobileNav() {
  const { user, logout } = useAuth();
  const pathname = usePathname();
  const [open, setOpen] = useState(false);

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
        <SheetContent side="left">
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

          <nav aria-label="Основно меню">
            <ul>
              {navItemsFor(user.role.value).map((item) => {
                const active = isActive(pathname, item.href);
                return (
                  <li key={item.href}>
                    <Link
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
                    </Link>
                  </li>
                );
              })}
              <li>
                <Link
                  href="/profile"
                  onClick={close}
                  aria-current={
                    isActive(pathname, "/profile") ? "page" : undefined
                  }
                  className={cn(
                    linkBase,
                    isActive(pathname, "/profile")
                      ? "border-shell-active bg-layer-hover"
                      : "border-transparent",
                  )}
                >
                  Профил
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
        </SheetContent>
      </Sheet>
    </div>
  );
}
