"use client";

import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";

import { useRequireAuth } from "@/app/use-require-auth";
import { Button } from "@/components/ui/button";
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
import Pagination from "./pagination";
import { InlineError, Loading, ToolGridSkeleton } from "./status-views";
import ToolGrid from "./tool-grid";

type LoadError = "invalid" | "network" | "other";

/** The outcome of one list request, tagged with the request it belongs to. */
type ListResult = {
  key: string;
  page: Paginated<ToolListItem> | null;
  error: LoadError | null;
};

const NO_OPTIONS: FilterOptions = { roles: [], categories: [], tags: [] };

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

  // Only when the list came back empty: does the user have own tools that wait for approval (or were
  // rejected)? They are not in the catalogue any more, so point to Профил. One extra request, only
  // in that case; it looks at the newest page of `mine=1`, which is enough for a hint. Keyed like the
  // list so a late answer for an old query is ignored. A failed request just shows no hint.
  const listedEmpty =
    result?.key === key && result.error === null && result.page?.data.length === 0;
  const [ownWaiting, setOwnWaiting] = useState<{ key: string; waiting: boolean } | null>(null);
  useEffect(() => {
    if (status !== "authenticated" || !listedEmpty) {
      return;
    }
    let cancelled = false;
    api
      .get<Paginated<ToolListItem>>("/api/tools?mine=1")
      .then((own) => {
        if (!cancelled) {
          setOwnWaiting({
            key,
            waiting: own.data.some((tool) => tool.status && tool.status.value !== "approved"),
          });
        }
      })
      .catch(() => undefined);
    return () => {
      cancelled = true;
    };
  }, [status, listedEmpty, key]);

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
    return <Loading />;
  }

  const current = result?.key === key ? result : null;
  const loading = current === null;
  // While the next result loads, keep showing the previous cards (dimmed).
  const shown = (current ?? result)?.page ?? null;
  const error = current?.error ?? null;

  return (
    <div className="flex flex-col gap-8">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-heading-03 text-text-primary">Инструменти</h1>
          {shown && (
            <p className="text-body-compact text-text-secondary">
              Намерени: {shown.meta.total}
            </p>
          )}
        </div>
        <Button size="lg" asChild>
          <Link href="/tools/new">Добави инструмент</Link>
        </Button>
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
        <InlineError
          action={
            error === "invalid" ? (
              <Button variant="ghost" onClick={handleClear}>
                Изчисти филтрите
              </Button>
            ) : (
              <Button
                variant="secondary"
                onClick={() => setReload((count) => count + 1)}
              >
                Опитай отново
              </Button>
            )
          }
        >
          {ERROR_MESSAGES[error]}
        </InlineError>
      ) : shown === null ? (
        <ToolGridSkeleton />
      ) : shown.data.length === 0 ? (
        <div className="flex flex-col items-start gap-4">
          {hasFilters(filters) ? (
            <>
              <p className="text-body text-text-secondary">
                Няма инструменти по тези филтри.
              </p>
              <Button variant="ghost" onClick={handleClear}>
                Изчисти филтрите
              </Button>
            </>
          ) : (
            // No second primary button: the page header already has one.
            <p className="text-body text-text-secondary">
              Още няма добавени инструменти.
            </p>
          )}
          {ownWaiting?.key === key && ownWaiting.waiting && (
            <p className="text-body-compact text-text-secondary">
              Твоите инструменти, които чакат одобрение, са в{" "}
              <Link
                href="/profile"
                className="focus-ring text-link underline underline-offset-2"
              >
                Профил
              </Link>
              .
            </p>
          )}
        </div>
      ) : (
        <>
          <ToolGrid tools={shown.data} busy={loading} headingLevel={2} />
          <Pagination
            meta={shown.meta}
            hrefForPage={(page) => hrefFor({ ...filters, page })}
          />
        </>
      )}
    </div>
  );
}
