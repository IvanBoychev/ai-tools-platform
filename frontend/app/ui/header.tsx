"use client";

import Link from "next/link";

import { useAuth } from "@/app/auth-provider";
import Clock from "@/app/ui/clock";

export default function Header() {
  const { status, user, logout } = useAuth();

  return (
    <header className="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
      <div className="mx-auto flex h-14 w-full max-w-5xl items-center justify-between px-4">
        <Link href="/" className="text-lg font-semibold tracking-tight">
          AI инструменти
        </Link>

        {/* Reserve the space while loading so the header does not jump. */}
        <div className="flex min-h-9 items-center gap-4">
          <Clock />
          {status === "authenticated" && user && (
            <>
              <Link
                href="/tools"
                className="text-sm font-medium hover:underline"
              >
                Инструменти
              </Link>
              <Link
                href="/dashboard"
                className="text-sm font-medium hover:underline"
              >
                Табло
              </Link>
              <span className="text-sm text-zinc-700 dark:text-zinc-300">
                {user.name}{" "}
                <span className="text-zinc-500 dark:text-zinc-400">
                  (ID: {user.id})
                </span>
              </span>
              <button
                type="button"
                onClick={() => void logout()}
                className="rounded-md border border-zinc-300 px-3 py-1.5 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-900"
              >
                Изход
              </button>
            </>
          )}
          {status === "guest" && (
            <Link
              href="/login"
              className="rounded-md bg-zinc-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-300"
            >
              Вход
            </Link>
          )}
        </div>
      </div>
    </header>
  );
}
