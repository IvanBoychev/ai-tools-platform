"use client";

import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";

import { useRequireAuth } from "@/app/use-require-auth";
import {
  api,
  ApiError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";
import type { Category, Paginated, RoleOption, Tag, ToolListItem } from "@/lib/types";

import FilterBar, { type FilterOptions } from "./filter-bar";
import {
  buildQuery,
  EMPTY_FILTERS,
  hasFilters,
  readFilters,
  type Filters,
} from "./query";
import ToolCard from "./tool-card";

type LoadError = "invalid" | "network" | "other";

/** The outcome of one list request, tagged with the request it belongs to. */
type ListResult = {
  key: string;
  page: Paginated<ToolListItem> | null;
  error: LoadError | null;
};

const NO_OPTIONS: FilterOptions = { roles: [], categories: [], tags: [] };

const BUTTON_CLASS =
  "rounded-md border border-zinc-300 px-3 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-900";

const ERROR_MESSAGES: Record<LoadError, string> = {
  invalid: "Невалиден филтър в адреса.",
  network: "Няма връзка със сървъра.",
  other: "Възникна грешка. Опитай отново.",
};

function toLoadError(error: unknown): LoadError {
  if (error instanceof ValidationError) {
    return "invalid"; // e.g. a hand-edited ?role=xyz
  }
  if (error instanceof ApiError) {
    return "other";
  }
  return "network"; // fetch() itself failed
}

export default function ToolsBrowser() {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const { status, refresh } = useRequireAuth();

  const filters = readFilters(searchParams);
  const query = buildQuery(filters);

  const [reload, setReload] = useState(0);
  const [result, setResult] = useState<ListResult | null>(null);
  const [options, setOptions] = useState<FilterOptions>(NO_OPTIONS);
  const [optionsFailed, setOptionsFailed] = useState(false);

  // Data for the filter dropdowns, loaded once the user is known.
  useEffect(() => {
    if (status !== "authenticated") {
      return;
    }
    let cancelled = false;
    Promise.all([
      api.get<RoleOption[]>("/api/roles"),
      api.get<Category[]>("/api/categories"),
      api.get<Tag[]>("/api/tags"),
    ])
      .then(([roles, categories, tags]) => {
        if (!cancelled) {
          setOptions({ roles, categories, tags });
          setOptionsFailed(false);
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        if (error instanceof UnauthenticatedError) {
          void refresh(); // status -> guest, the guard redirects to /login
        } else {
          setOptionsFailed(true);
        }
      });
    return () => {
      cancelled = true;
    };
  }, [status, refresh]);

  // The list. Keyed by the normalized query (+ a counter for "retry"), so a
  // result that arrives late for an old query is dropped.
  const key = `${query}#${reload}`;
  useEffect(() => {
    if (status !== "authenticated") {
      return;
    }
    let cancelled = false;
    api
      .get<Paginated<ToolListItem>>(`/api/tools${query ? `?${query}` : ""}`)
      .then((page) => {
        if (!cancelled) {
          setResult({ key, page, error: null });
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        if (error instanceof UnauthenticatedError) {
          void refresh();
        } else {
          setResult({ key, page: null, error: toLoadError(error) });
        }
      });
    return () => {
      cancelled = true;
    };
  }, [status, query, key, refresh]);

  const hrefFor = useCallback(
    (next: Filters) => {
      const nextQuery = buildQuery(next);
      return nextQuery ? `${pathname}?${nextQuery}` : pathname;
    },
    [pathname],
  );

  // Any filter change goes back to page 1 (`page` is not part of `changes`).
  const change = useCallback(
    (changes: Partial<Filters>, mode: "push" | "replace" = "push") => {
      router[mode](hrefFor({ ...filters, ...changes, page: 1 }), {
        scroll: false,
      });
    },
    // `filters` is rebuilt on every render; its content comes from `query`.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [router, hrefFor, query],
  );

  const handleSearch = useCallback(
    (search: string) => change({ search }, "replace"),
    [change],
  );
  const handleClear = useCallback(
    () => router.push(hrefFor(EMPTY_FILTERS), { scroll: false }),
    [router, hrefFor],
  );

  if (status !== "authenticated") {
    return <p className="text-zinc-600 dark:text-zinc-400">Зареждане…</p>;
  }

  const current = result?.key === key ? result : null;
  const loading = current === null;
  // While the next result loads, keep showing the previous cards (dimmed).
  const shown = (current ?? result)?.page ?? null;
  const error = current?.error ?? null;

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">
            AI инструменти
          </h1>
          {shown && (
            <p className="text-sm text-zinc-600 dark:text-zinc-400">
              Намерени: {shown.meta.total}
            </p>
          )}
        </div>
        <Link
          href="/tools/new"
          className="rounded-md bg-zinc-900 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-300"
        >
          Добави инструмент
        </Link>
      </div>

      <FilterBar
        filters={filters}
        options={options}
        optionsFailed={optionsFailed}
        onChange={change}
        onSearch={handleSearch}
        onClear={handleClear}
      />

      {error ? (
        <div
          role="alert"
          className="flex flex-col items-start gap-3 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
        >
          {ERROR_MESSAGES[error]}
          {error === "invalid" ? (
            <button type="button" onClick={handleClear} className={BUTTON_CLASS}>
              Изчисти филтрите
            </button>
          ) : (
            <button
              type="button"
              onClick={() => setReload((count) => count + 1)}
              className={BUTTON_CLASS}
            >
              Опитай отново
            </button>
          )}
        </div>
      ) : shown === null ? (
        <p className="text-zinc-600 dark:text-zinc-400">Зареждане…</p>
      ) : shown.data.length === 0 ? (
        <div className="flex flex-col items-start gap-3 text-zinc-600 dark:text-zinc-400">
          {hasFilters(filters) ? (
            <>
              <p>Няма инструменти по тези филтри.</p>
              <button type="button" onClick={handleClear} className={BUTTON_CLASS}>
                Изчисти филтрите
              </button>
            </>
          ) : (
            <p>Още няма добавени инструменти.</p>
          )}
        </div>
      ) : (
        <>
          <div
            aria-busy={loading}
            className={`grid gap-4 sm:grid-cols-2 lg:grid-cols-3 ${loading ? "opacity-60" : ""}`}
          >
            {shown.data.map((tool) => (
              <ToolCard key={tool.id} tool={tool} />
            ))}
          </div>

          {shown.meta.last_page > 1 && (
            <nav
              aria-label="Страници"
              className="flex items-center justify-between gap-3"
            >
              {shown.meta.current_page > 1 ? (
                <Link
                  href={hrefFor({ ...filters, page: shown.meta.current_page - 1 })}
                  className={BUTTON_CLASS}
                >
                  ← Предишна
                </Link>
              ) : (
                <span />
              )}
              <span className="text-sm text-zinc-600 dark:text-zinc-400">
                Страница {shown.meta.current_page} от {shown.meta.last_page}
              </span>
              {shown.meta.current_page < shown.meta.last_page ? (
                <Link
                  href={hrefFor({ ...filters, page: shown.meta.current_page + 1 })}
                  className={BUTTON_CLASS}
                >
                  Следваща →
                </Link>
              ) : (
                <span />
              )}
            </nav>
          )}
        </>
      )}
    </div>
  );
}
