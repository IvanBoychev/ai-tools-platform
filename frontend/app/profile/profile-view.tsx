"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { useRequireAuth } from "@/app/use-require-auth";
import { Button } from "@/components/ui/button";
import { RoleTag } from "@/components/ui/tag";
import { Tile } from "@/components/ui/tile";
import { api, UnauthenticatedError } from "@/lib/api";
import type { Paginated, ToolListItem } from "@/lib/types";

import Pagination from "../tools/pagination";
import { ErrorBox, Loading } from "../tools/status-views";
import ToolGrid from "../tools/tool-grid";

type LoadResult = {
  key: string;
  page: Paginated<ToolListItem> | null;
  error: "network" | "other" | null;
};

/** `?page=N`: missing or invalid values fall back to 1 (same rule as /tools). */
function readPage(params: URLSearchParams): number {
  const page = Number.parseInt(params.get("page") ?? "", 10);
  return Number.isInteger(page) && page > 1 ? page : 1;
}

export default function ProfileView() {
  const { status, refresh } = useRequireAuth();
  const { user } = useAuth();
  const searchParams = useSearchParams();
  const page = readPage(searchParams);

  const [reload, setReload] = useState(0);
  const [result, setResult] = useState<LoadResult | null>(null);
  const key = `${page}#${reload}`;

  // Own tools only: `mine=1` is validated and applied by the backend.
  useEffect(() => {
    if (status !== "authenticated") {
      return;
    }
    let cancelled = false;
    const query = page > 1 ? `mine=1&page=${page}` : "mine=1";
    api
      .get<Paginated<ToolListItem>>(`/api/tools?${query}`)
      .then((data) => {
        if (!cancelled) {
          setResult({ key, page: data, error: null });
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        if (error instanceof UnauthenticatedError) {
          void refresh();
        } else {
          setResult({
            key,
            page: null,
            error: error instanceof TypeError ? "network" : "other",
          });
        }
      });
    return () => {
      cancelled = true;
    };
  }, [status, page, key, reload, refresh]);

  if (status !== "authenticated" || user === null) {
    return <Loading />;
  }

  const current = result?.key === key ? result : null;
  // While the next page loads, keep showing the previous cards (dimmed).
  const shown = (current ?? result)?.page ?? null;
  const loading = current === null;

  return (
    <div className="flex flex-col gap-8">
      <h1 className="text-heading-03 text-text-primary">Профил</h1>

      <Tile className="flex flex-col items-start gap-2">
        <p className="text-heading-01">{user.name}</p>
        <p className="text-body-compact text-text-secondary">{user.email}</p>
        <RoleTag role={user.role.value}>{user.role.label}</RoleTag>
      </Tile>

      <Tile className="flex flex-wrap items-center justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h2 className="text-heading-01">Сигурност</h2>
          <p className="text-body-compact text-text-secondary">
            Двуфакторна защита:{" "}
            {user.two_factor_enabled ? "включена" : "изключена"}
          </p>
        </div>
        <Button variant="secondary" asChild>
          <Link href="/profile/security">Настройки за сигурност</Link>
        </Button>
      </Tile>

      <section aria-labelledby="my-tools" className="flex flex-col gap-4">
        <h2 id="my-tools" className="text-heading-02 text-text-primary">
          Моите инструменти
        </h2>

        {current?.error ? (
          <ErrorBox
            network={current.error === "network"}
            onRetry={() => setReload((count) => count + 1)}
          />
        ) : shown === null ? (
          <Loading />
        ) : shown.data.length === 0 ? (
          <div className="flex flex-col items-start gap-4">
            <p className="text-body text-text-secondary">
              Още нямаш добавени инструменти.
            </p>
            <Button asChild>
              <Link href="/tools/new">Добави инструмент</Link>
            </Button>
          </div>
        ) : (
          <>
            <ToolGrid tools={shown.data} busy={loading} showStatus />
            <Pagination
              meta={shown.meta}
              hrefForPage={(next) =>
                next > 1 ? `/profile?page=${next}` : "/profile"
              }
            />
          </>
        )}
      </section>
    </div>
  );
}
