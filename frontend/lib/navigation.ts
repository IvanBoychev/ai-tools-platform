import type { RoleValue } from "@/lib/types";

/** `roles` omitted = visible to everyone. */
export type NavItem = {
  href: string;
  label: string;
  roles?: RoleValue[];
};

/** One source for the desktop nav and the mobile sheet. */
export const NAV_ITEMS: NavItem[] = [
  { href: "/dashboard", label: "Табло" },
  { href: "/tools", label: "Инструменти" },
  { href: "/users", label: "Потребители", roles: ["owner"] },
];

/**
 * Items the given role may see. This is UX only: the backend is the real
 * security boundary (a hidden link does not protect the page).
 */
export function navItemsFor(role: RoleValue): NavItem[] {
  return NAV_ITEMS.filter((item) => !item.roles || item.roles.includes(role));
}

/** `/tools/12` and `/tools/new` activate „Инструменти“; `/toolsx` does not. */
export function isActive(pathname: string, href: string): boolean {
  return pathname === href || pathname.startsWith(`${href}/`);
}
