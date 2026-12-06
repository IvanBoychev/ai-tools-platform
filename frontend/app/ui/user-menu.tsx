"use client";

import { ChevronDownIcon } from "lucide-react";
import Link from "next/link";

import { useAuth } from "@/app/auth-provider";
import { ThemeMenuItems } from "@/app/ui/theme-choice";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { RoleTag } from "@/components/ui/tag";

/** Desktop user menu (lg+). The mobile equivalent is in mobile-nav.tsx. */
export default function UserMenu() {
  const { user, logout } = useAuth();

  if (!user) {
    return null;
  }

  return (
    <div className="hidden lg:block">
      {/* Non-modal: a menu is a popover, not a dialog. The modal default hides the skip link, header and main with aria-hidden while they stay focusable (axe aria-hidden-focus, Carbon audit M4). */}
      <DropdownMenu modal={false}>
        <DropdownMenuTrigger className="focus-ring flex h-12 items-center gap-2 px-4 text-body-compact text-text-on-color hover:bg-layer-hover/10 data-[state=open]:bg-layer-hover/10">
          {user.name}
          <ChevronDownIcon className="size-4" aria-hidden />
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="min-w-64">
          {/* Not interactive: just who is logged in. */}
          <div className="flex flex-col gap-1 px-4 py-2">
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
          </div>
          <DropdownMenuSeparator />
          <DropdownMenuItem asChild>
            <Link href="/profile">Профил</Link>
          </DropdownMenuItem>
          <DropdownMenuItem asChild>
            <Link href="/profile/security">Сигурност</Link>
          </DropdownMenuItem>
          <DropdownMenuSeparator />
          <ThemeMenuItems />
          <DropdownMenuSeparator />
          <DropdownMenuItem onSelect={() => void logout()}>
            Изход
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>
    </div>
  );
}
