"use client";

import { useCallback, useEffect, useState } from "react";

import { useRequireAuth } from "@/app/use-require-auth";
import {
  api,
  ApiError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";

/** `forbidden`: the API said 403 (not the owner). `invalid`: 422 for a hand-edited filter in the URL. */
export type LoadError = "forbidden" | "invalid" | "network" | "other";

/** The outcome of one request, tagged with the request it belongs to. */
type Result<T> = { key: string; data: T | null; error: LoadError | null };

function toLoadError(error: unknown): LoadError {
  if (error instanceof ValidationError) {
    return "invalid";
  }
  if (error instanceof ApiError) {
    return error.status === 403 ? "forbidden" : "other";
  }
  return "network"; // fetch() itself failed
}

/**
 * GET one admin API path once the user is known (the same loading pattern as `/tools`). There is
 * deliberately no client-side role check: the API answers 403 and the page shows that.
 *
 * `data` keeps the previous answer while the next one loads (`loading`), so a list is dimmed
 * instead of blanked; a result that arrives late for an old path is dropped. `reload()` asks again.
 */
export function useAdminData<T>(path: string) {
  const { status, refresh } = useRequireAuth();
  const [reload, setReload] = useState(0);
  const [result, setResult] = useState<Result<T> | null>(null);
  const key = `${path}#${reload}`;

  useEffect(() => {
    if (status !== "authenticated") {
      return;
    }
    let cancelled = false;
    api
      .get<T>(path)
      .then((data) => {
        if (!cancelled) {
          setResult({ key, data, error: null });
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        if (error instanceof UnauthenticatedError) {
          void refresh(); // status -> guest, the guard redirects to /login
        } else {
          setResult({ key, data: null, error: toLoadError(error) });
        }
      });
    return () => {
      cancelled = true;
    };
  }, [status, path, key, refresh]);

  const current = result?.key === key ? result : null;

  return {
    authenticated: status === "authenticated",
    loading: current === null,
    data: (current ?? result)?.data ?? null,
    error: current?.error ?? null,
    reload: useCallback(() => setReload((count) => count + 1), []),
  };
}
