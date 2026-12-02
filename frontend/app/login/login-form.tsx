"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { api, TooManyRequestsError, ValidationError } from "@/lib/api";

/** Maps an error thrown by the API client to a Bulgarian message. */
function errorMessage(error: unknown): string {
  if (error instanceof ValidationError) {
    // For login, a 422 means wrong credentials. The backend does not say
    // which part was wrong, and neither do we.
    return "Невалиден имейл или парола.";
  }
  if (error instanceof TooManyRequestsError) {
    return error.retryAfter === null
      ? "Твърде много опити. Опитай отново след малко."
      : `Твърде много опити. Опитай отново след ${error.retryAfter} сек.`;
  }
  return "Възникна грешка. Опитай отново.";
}

export default function LoginForm() {
  const router = useRouter();
  const { status, refresh } = useAuth();
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  // Already logged in? Skip the form. With Cache Components this page can be
  // kept alive (hidden) by Activity, and the effect re-runs when it is shown.
  useEffect(() => {
    if (status === "authenticated") {
      router.replace("/dashboard");
    }
  }, [status, router]);

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);

    setPending(true);
    setError(null);
    try {
      await api.post("/login", {
        email: data.get("email"),
        password: data.get("password"),
      });
      await refresh();
      // Activity keeps this page's DOM alive after navigation, so clear the
      // typed password explicitly.
      form.reset();
      router.replace("/dashboard");
    } catch (caught) {
      setError(errorMessage(caught));
    } finally {
      setPending(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4">
      {error && (
        <div
          role="alert"
          className="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
        >
          {error}
        </div>
      )}

      <label className="flex flex-col gap-1 text-sm font-medium">
        Имейл
        <input
          type="email"
          name="email"
          autoComplete="email"
          required
          className="rounded-md border border-zinc-300 bg-white px-3 py-2 text-base font-normal dark:border-zinc-700 dark:bg-zinc-900"
        />
      </label>

      <label className="flex flex-col gap-1 text-sm font-medium">
        Парола
        <input
          type="password"
          name="password"
          autoComplete="current-password"
          required
          className="rounded-md border border-zinc-300 bg-white px-3 py-2 text-base font-normal dark:border-zinc-700 dark:bg-zinc-900"
        />
      </label>

      <button
        type="submit"
        disabled={pending}
        className="rounded-md bg-zinc-900 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-60 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-300"
      >
        {pending ? "Влизане…" : "Вход"}
      </button>
    </form>
  );
}
