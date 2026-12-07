"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { Button } from "@/components/ui/button";
import { Field, Select } from "@/components/ui/field";
import { api, UnauthenticatedError } from "@/lib/api";
import {
  AUDIT_GROUPS,
  auditActionLabel,
  auditDetails,
} from "@/lib/admin";
import { formatDateTime } from "@/lib/format";
import type { AuditLogEntry, Paginated, User } from "@/lib/types";

import Pagination from "../../tools/pagination";
import { Loading } from "../../tools/status-views";
import { LoadFailure } from "../admin-states";
import { useAdminData } from "../use-admin-data";
import {
  buildAuditQuery,
  EMPTY_AUDIT_FILTERS,
  hasAuditFilters,
  readAuditFilters,
  type AuditFilters,
} from "./query";

/** Who did it: an event without a user is a failed login (nobody is known) or an account that is gone. */
function actor(entry: AuditLogEntry): string {
  if (entry.user) {
    return entry.user.name;
  }
  return entry.action === "auth.login_failed" ? "Непознат" : "Изтрит потребител";
}

/** The „Детайли“ lines of a row, from the whitelist formatter (never raw metadata). */
function Details({ entry }: { entry: AuditLogEntry }) {
  const lines = auditDetails(entry);
  if (lines.length === 0) {
    return (
      <>
        <span aria-hidden>—</span>
        <span className="sr-only">Няма детайли</span>
      </>
    );
  }
  return (
    <ul className="flex flex-col gap-1">
      {lines.map((line) => (
        <li key={line} className="break-words">
          {line}
        </li>
      ))}
    </ul>
  );
}

/** The audit log, newest first: who did what to which object, from which IP. Read-only. */
export default function AuditLog() {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const { refresh } = useAuth();

  const filters = readAuditFilters(searchParams);
  const query = buildAuditQuery(filters);
  const { authenticated, loading, data, error, reload } = useAdminData<
    Paginated<AuditLogEntry>
  >(`/api/admin/audit-logs${query ? `?${query}` : ""}`);

  const [users, setUsers] = useState<User[]>([]);
  const [optionsFailed, setOptionsFailed] = useState(false);

  // Options of the user filter.
  useEffect(() => {
    if (!authenticated) {
      return;
    }
    let cancelled = false;
    api
      .get<User[]>("/api/users")
      .then((loaded) => {
        if (!cancelled) {
          setUsers(loaded);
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
    (next: AuditFilters) => {
      const nextQuery = buildAuditQuery(next);
      return nextQuery ? `${pathname}?${nextQuery}` : pathname;
    },
    [pathname],
  );

  if (!authenticated) {
    return <Loading />;
  }
  if (error !== null) {
    return <LoadFailure error={error} onRetry={reload} clearHref={pathname} />;
  }

  // Any filter change goes back to page 1.
  const change = (changes: Partial<AuditFilters>) =>
    router.push(hrefFor({ ...filters, ...changes, page: 1 }), { scroll: false });

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-1">
        <h1 className="text-heading-03 text-text-primary">Одит лог</h1>
        {data && (
          <p className="text-body-compact text-text-secondary">
            Записи: {data.meta.total}
          </p>
        )}
      </div>

      <div className="flex flex-col gap-4">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Вид действие">
            <Select
              onBackground
              value={filters.action}
              onChange={(event) => change({ action: event.target.value })}
            >
              <option value="">Всички действия</option>
              {AUDIT_GROUPS.map((group) => (
                <option key={group.value} value={group.value}>
                  {group.label}
                </option>
              ))}
            </Select>
          </Field>
          <Field label="Потребител">
            <Select
              onBackground
              value={filters.user}
              onChange={(event) => change({ user: event.target.value })}
            >
              <option value="">Всички потребители</option>
              {users.map((user) => (
                <option key={user.id} value={String(user.id)}>
                  {user.name}
                </option>
              ))}
            </Select>
          </Field>
        </div>
        {hasAuditFilters(filters) && (
          <Button
            variant="ghost"
            className="self-start"
            onClick={() => router.push(hrefFor(EMPTY_AUDIT_FILTERS), { scroll: false })}
          >
            Изчисти филтрите
          </Button>
        )}
        {optionsFailed && (
          <p className="text-helper text-text-secondary">
            Списъкът с потребители не можа да се зареди.
          </p>
        )}
      </div>

      {data === null ? (
        <Loading />
      ) : data.data.length === 0 ? (
        <p className="text-body text-text-secondary">Няма записи по тези филтри.</p>
      ) : (
        <>
          <div aria-busy={loading} className={loading ? "opacity-60" : undefined}>
            {/* md and up: table */}
            <table className="hidden w-full border-collapse bg-layer text-left text-body-compact text-text-primary md:table">
              <caption className="sr-only">Одит лог, най-новите първи</caption>
              <thead>
                <tr className="bg-layer-2">
                  {["Кога", "Кой", "Действие", "Обект", "Детайли", "IP"].map(
                    (heading) => (
                      <th key={heading} scope="col" className="px-4 py-3 font-semibold">
                        {heading}
                      </th>
                    ),
                  )}
                </tr>
              </thead>
              <tbody>
                {data.data.map((entry) => (
                  <tr key={entry.id} className="border-b border-border-subtle align-top">
                    <td className="px-4 py-3 whitespace-nowrap">
                      {formatDateTime(entry.created_at)}
                    </td>
                    <td className="px-4 py-3">{actor(entry)}</td>
                    <td className="px-4 py-3">{auditActionLabel(entry.action)}</td>
                    <td className="px-4 py-3 break-words">
                      {entry.subject?.label ?? "—"}
                    </td>
                    <td className="px-4 py-3">
                      <Details entry={entry} />
                    </td>
                    <td className="px-4 py-3 whitespace-nowrap">{entry.ip ?? "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>

            {/* below md: stacked list */}
            <ul className="bg-layer md:hidden">
              {data.data.map((entry) => (
                <li
                  key={entry.id}
                  className="flex flex-col items-start gap-1 border-b border-border-subtle p-4"
                >
                  <span className="text-heading-01 text-text-primary">
                    {auditActionLabel(entry.action)}
                  </span>
                  <span className="text-body-compact text-text-secondary">
                    {formatDateTime(entry.created_at)} · {actor(entry)}
                  </span>
                  {entry.subject?.label && (
                    <span className="text-body-compact break-words">
                      {entry.subject.label}
                    </span>
                  )}
                  <div className="text-body-compact text-text-secondary">
                    <Details entry={entry} />
                  </div>
                  <span className="text-helper text-text-secondary">
                    IP: {entry.ip ?? "—"}
                  </span>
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
