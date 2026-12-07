"use client";

import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { Button } from "@/components/ui/button";
import { Field, Input, Select } from "@/components/ui/field";
import { RoleTag, StatusTag } from "@/components/ui/tag";
import { api, UnauthenticatedError } from "@/lib/api";
import { STATUS_OPTIONS } from "@/lib/admin";
import { formatDate } from "@/lib/format";
import type { AdminTool, Category, Paginated, RoleOption } from "@/lib/types";

import Pagination from "../../tools/pagination";
import { Loading } from "../../tools/status-views";
import { LoadFailure } from "../admin-states";
import { useAdminData } from "../use-admin-data";
import {
  buildAdminQuery,
  EMPTY_ADMIN_FILTERS,
  hasAdminFilters,
  readAdminFilters,
  type AdminFilters,
} from "./query";

const SEARCH_DEBOUNCE_MS = 300;

/** Every tool in every status, with filters in the URL. The name links to the tool page, which carries the review actions. */
export default function AdminTools() {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const { refresh } = useAuth();

  const filters = readAdminFilters(searchParams);
  const query = buildAdminQuery(filters);
  const { authenticated, loading, data, error, reload } = useAdminData<
    Paginated<AdminTool>
  >(`/api/admin/tools${query ? `?${query}` : ""}`);

  const [roles, setRoles] = useState<RoleOption[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [optionsFailed, setOptionsFailed] = useState(false);

  // What is typed in the search box; the URL stays the source of truth for the applied search
  // (see app/tools/filter-bar.tsx for why this is adjusted while rendering).
  const [text, setText] = useState(filters.q);
  const [seenUrlSearch, setSeenUrlSearch] = useState(filters.q);
  if (filters.q !== seenUrlSearch) {
    setSeenUrlSearch(filters.q);
    if (filters.q !== text.trim()) {
      setText(filters.q);
    }
  }

  // Options of the role and category filters.
  useEffect(() => {
    if (!authenticated) {
      return;
    }
    let cancelled = false;
    Promise.all([
      api.get<RoleOption[]>("/api/roles"),
      api.get<Category[]>("/api/categories"),
    ])
      .then(([loadedRoles, loadedCategories]) => {
        if (!cancelled) {
          setRoles(loadedRoles);
          setCategories(loadedCategories);
          setOptionsFailed(false);
        }
      })
      .catch((caught: unknown) => {
        if (cancelled) {
          return;
        }
        if (caught instanceof UnauthenticatedError) {
          void refresh();
        } else {
          setOptionsFailed(true);
        }
      });
    return () => {
      cancelled = true;
    };
  }, [authenticated, refresh]);

  const hrefFor = useCallback(
    (next: AdminFilters) => {
      const nextQuery = buildAdminQuery(next);
      return nextQuery ? `${pathname}?${nextQuery}` : pathname;
    },
    [pathname],
  );

  // Any filter change goes back to page 1.
  const change = useCallback(
    (changes: Partial<AdminFilters>, mode: "push" | "replace" = "push") => {
      router[mode](hrefFor({ ...filters, ...changes, page: 1 }), {
        scroll: false,
      });
    },
    // `filters` is rebuilt on every render; its content comes from `query`.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [router, hrefFor, query],
  );

  // Debounce: apply the typed text 300 ms after the last keystroke.
  useEffect(() => {
    const trimmed = text.trim();
    if (trimmed === filters.q) {
      return;
    }
    const timer = setTimeout(() => change({ q: trimmed }, "replace"), SEARCH_DEBOUNCE_MS);
    return () => clearTimeout(timer);
  }, [text, filters.q, change]);

  if (!authenticated) {
    return <Loading />;
  }
  if (error !== null) {
    return <LoadFailure error={error} onRetry={reload} clearHref={pathname} />;
  }

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-1">
        <h1 className="text-heading-03 text-text-primary">Всички инструменти</h1>
        {data && (
          <p className="text-body-compact text-text-secondary">
            Намерени: {data.meta.total}
          </p>
        )}
      </div>

      <div className="flex flex-col gap-4">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Field label="Търсене по име">
            <Input
              onBackground
              type="search"
              value={text}
              onChange={(event) => setText(event.target.value)}
              maxLength={120}
              placeholder="Търси по име…"
            />
          </Field>
          <Field label="Статус">
            <Select
              onBackground
              value={filters.status}
              onChange={(event) => change({ status: event.target.value })}
            >
              <option value="">Всички статуси</option>
              {STATUS_OPTIONS.map((status) => (
                <option key={status.value} value={status.value}>
                  {status.label}
                </option>
              ))}
            </Select>
          </Field>
          <Field label="Категория">
            <Select
              onBackground
              value={filters.category}
              onChange={(event) => change({ category: event.target.value })}
            >
              <option value="">Всички категории</option>
              {categories.map((category) => (
                <option key={category.id} value={category.slug}>
                  {category.name}
                </option>
              ))}
            </Select>
          </Field>
          <Field label="Роля на автора">
            <Select
              onBackground
              value={filters.role}
              onChange={(event) => change({ role: event.target.value })}
            >
              <option value="">Всички роли</option>
              {roles.map((role) => (
                <option key={role.value} value={role.value}>
                  {role.label}
                </option>
              ))}
            </Select>
          </Field>
        </div>

        {(hasAdminFilters(filters) || text !== "") && (
          <Button
            variant="ghost"
            className="self-start"
            onClick={() => {
              setText("");
              router.push(hrefFor(EMPTY_ADMIN_FILTERS), { scroll: false });
            }}
          >
            Изчисти филтрите
          </Button>
        )}
        {optionsFailed && (
          <p className="text-helper text-text-secondary">
            Филтрите не можаха да се заредят.
          </p>
        )}
      </div>

      {data === null ? (
        <Loading />
      ) : data.data.length === 0 ? (
        <p className="text-body text-text-secondary">
          Няма инструменти по тези филтри.
        </p>
      ) : (
        <>
          <div aria-busy={loading} className={loading ? "opacity-60" : undefined}>
            {/* md and up: table */}
            <table className="hidden w-full border-collapse bg-layer text-left text-body-compact text-text-primary md:table">
              <caption className="sr-only">Всички инструменти</caption>
              <thead>
                <tr className="bg-layer-2">
                  {["Име", "Категория", "Автор", "Роля", "Статус", "Обновен"].map(
                    (heading) => (
                      <th key={heading} scope="col" className="px-4 py-3 font-semibold">
                        {heading}
                      </th>
                    ),
                  )}
                </tr>
              </thead>
              <tbody>
                {data.data.map((tool) => (
                  <tr key={tool.id} className="border-b border-border-subtle align-top">
                    <td className="px-4 py-3">
                      <ToolLink tool={tool} />
                    </td>
                    <td className="px-4 py-3">
                      {tool.categories.map((category) => category.name).join(", ")}
                    </td>
                    <td className="px-4 py-3">
                      {tool.creator ? tool.creator.name : "Изтрит потребител"}
                    </td>
                    <td className="px-4 py-3">
                      {tool.creator && (
                        <RoleTag role={tool.creator.role.value}>
                          {tool.creator.role.label}
                        </RoleTag>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <StatusTag status={tool.status.value}>{tool.status.label}</StatusTag>
                    </td>
                    <td className="px-4 py-3 whitespace-nowrap">
                      {formatDate(tool.updated_at)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>

            {/* below md: stacked list */}
            <ul className="bg-layer md:hidden">
              {data.data.map((tool) => (
                <li
                  key={tool.id}
                  className="flex flex-col items-start gap-2 border-b border-border-subtle p-4"
                >
                  <ToolLink tool={tool} />
                  <StatusTag status={tool.status.value}>{tool.status.label}</StatusTag>
                  <div className="flex flex-wrap items-center gap-2 text-body-compact text-text-secondary">
                    <span>{tool.creator ? tool.creator.name : "Изтрит потребител"}</span>
                    {tool.creator && (
                      <RoleTag role={tool.creator.role.value}>
                        {tool.creator.role.label}
                      </RoleTag>
                    )}
                  </div>
                  <p className="text-helper text-text-secondary">
                    {tool.categories.map((category) => category.name).join(", ")}
                    {" · "}
                    Обновен {formatDate(tool.updated_at)}
                  </p>
                </li>
              ))}
            </ul>
          </div>
          <Pagination
            meta={data.meta}
            hrefForPage={(page) => hrefFor({ ...filters, page })}
          />
        </>
      )}
    </div>
  );
}

/** The name links to the tool page (the owner reviews there), so every status is actionable. */
function ToolLink({ tool }: { tool: AdminTool }) {
  return (
    <Link
      href={`/tools/${tool.id}`}
      className="focus-ring break-words text-link hover:underline"
    >
      {tool.name}
    </Link>
  );
}
