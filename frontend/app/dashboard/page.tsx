"use client";

import Link from "next/link";

import { useRequireAuth } from "@/app/use-require-auth";

import { ROLE_ACTIONS } from "./role-actions";

const ACTION_CLASS =
  "flex items-center justify-between gap-2 rounded-md border border-zinc-300 px-4 py-3 text-left text-sm font-medium dark:border-zinc-700";

// Client Component: it reads the logged-in user from AuthProvider. The guest
// redirect (in useRequireAuth) is UX only; the backend is the security boundary.
export default function DashboardPage() {
  const { status, user } = useRequireAuth();

  if (status !== "authenticated" || !user) {
    return <p className="text-zinc-600 dark:text-zinc-400">Зареждане…</p>;
  }

  const actions = ROLE_ACTIONS[user.role.value];

  return (
    <div className="flex flex-col gap-6">
      <h1 className="text-2xl font-semibold tracking-tight">
        Здравей, {user.name}! Ти си с роля: {user.role.label}.
      </h1>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {actions.map((action) =>
          action.href ? (
            <Link
              key={action.label}
              href={action.href}
              className={`${ACTION_CLASS} hover:bg-zinc-100 dark:hover:bg-zinc-900`}
            >
              {action.label}
            </Link>
          ) : (
            <button
              key={action.label}
              type="button"
              disabled
              className={`${ACTION_CLASS} opacity-60`}
            >
              {action.label}
              <span className="rounded bg-zinc-200 px-1.5 py-0.5 text-xs dark:bg-zinc-800">
                Скоро
              </span>
            </button>
          ),
        )}
      </div>
    </div>
  );
}
