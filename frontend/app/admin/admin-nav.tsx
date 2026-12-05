"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

import { useAuth } from "@/app/auth-provider";
import { usePendingCount } from "@/lib/pending-count";
import { cn } from "@/lib/utils";

type Section = { href: string; label: string; exact?: boolean };

const SECTIONS: Section[] = [
  { href: "/admin", label: "Чакащи", exact: true },
  { href: "/admin/tools", label: "Инструменти" },
  { href: "/admin/audit", label: "Одит лог" },
  { href: "/admin/settings", label: "Настройки" },
];

/**
 * Sub-navigation of the admin area, as links. `pathname` is null in the Suspense fallback
 * (same links, no active state). Hidden for non-owners as a courtesy; the pages ask the API and
 * show the 403 view themselves, so this is not a security check.
 */
export function AdminNavView({ pathname }: { pathname: string | null }) {
  const { user } = useAuth();
  const pending = usePendingCount();

  // UX only: someone else who opens /admin gets the page's own 403 view, without a menu to use.
  if (user?.role.value !== "owner") {
    return null;
  }

  return (
    <nav aria-label="Администрация">
      <ul className="flex flex-wrap gap-x-1 border-b border-border-subtle">
        {SECTIONS.map((section) => {
          const active =
            pathname !== null &&
            (section.exact
              ? pathname === section.href
              : pathname === section.href ||
                pathname.startsWith(`${section.href}/`));
          return (
            <li key={section.href}>
              <Link
                href={section.href}
                aria-current={active ? "page" : undefined}
                className={cn(
                  "focus-ring flex h-10 items-center px-4 text-body-compact text-text-primary hover:bg-layer-hover",
                  active
                    ? "shadow-[inset_0_-2px_0_0_var(--interactive)]"
                    : "text-text-secondary",
                )}
              >
                {section.label}
                {section.exact && pending !== null && pending > 0 && (
                  <span data-testid="pending-count">&nbsp;({pending})</span>
                )}
              </Link>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}

/** usePathname() must render inside <Suspense> under cacheComponents (see layout.tsx). */
export default function AdminNav() {
  return <AdminNavView pathname={usePathname()} />;
}
