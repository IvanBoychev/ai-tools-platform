"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

import { useAuth } from "@/app/auth-provider";
import NavBadge from "@/app/ui/nav-badge";
import { isActive, navItemsFor } from "@/lib/navigation";
import { cn } from "@/lib/utils";

/**
 * Desktop nav (lg+). The mobile sheet reads the same config.
 * `pathname` is null in the Suspense fallback: same links, no active state.
 */
export function MainNavView({ pathname }: { pathname: string | null }) {
  const { user } = useAuth();

  if (!user) {
    return null;
  }

  return (
    <nav aria-label="Основно меню" className="hidden lg:block">
      <ul className="flex">
        {navItemsFor(user.role.value).map((item) => {
          const active = pathname !== null && isActive(pathname, item.href);
          return (
            <li key={item.href}>
              <Link
                href={item.href}
                aria-current={active ? "page" : undefined}
                className={cn(
                  "focus-ring flex h-12 items-center px-4 text-body-compact",
                  active
                    ? "text-text-on-color shadow-[inset_0_-2px_0_0_var(--shell-active)]"
                    : "text-shell-text-muted hover:bg-shell-hover hover:text-text-on-color",
                )}
              >
                {item.label}
                <NavBadge
                  badge={item.badge}
                  className="bg-text-on-color text-shell"
                />
              </Link>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}

/**
 * usePathname() is dynamic data under cacheComponents, so this must render
 * inside <Suspense> (see header.tsx); the fallback is `MainNavView` with null.
 */
export default function MainNav() {
  return <MainNavView pathname={usePathname()} />;
}
