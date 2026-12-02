"use client";

import { useRouter } from "next/navigation";
import { useEffect } from "react";

import { useAuth } from "@/app/auth-provider";

import { ROLE_ACTIONS } from "./role-actions";

// Client Component: it reads the logged-in user from AuthProvider. The guest
// redirect is for UX only; the backend is the security boundary.
export default function DashboardPage() {
  const router = useRouter();
  const { status, user } = useAuth();

  // /api/user answered 401 (or the backend is unreachable): go to the login page.
  useEffect(() => {
    if (status === "guest") {
      router.replace("/login");
    }
  }, [status, router]);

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
        {actions.map((action) => (
          <button
            key={action.label}
            type="button"
            disabled
            className="flex items-center justify-between gap-2 rounded-md border border-zinc-300 px-4 py-3 text-left text-sm font-medium opacity-60 dark:border-zinc-700"
          >
            {action.label}
            <span className="rounded bg-zinc-200 px-1.5 py-0.5 text-xs dark:bg-zinc-800">
              Скоро
            </span>
          </button>
        ))}
      </div>
    </div>
  );
}
