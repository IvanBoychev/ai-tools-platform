"use client";

import Link from "next/link";
import { useEffect, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { useRequireAuth } from "@/app/use-require-auth";
import { Button } from "@/components/ui/button";
import { RoleTag } from "@/components/ui/tag";
import { api, UnauthenticatedError } from "@/lib/api";
import type { Paginated, ToolListItem } from "@/lib/types";

import {
  ErrorBox,
  Loading,
  ToolGridSkeleton,
} from "../tools/status-views";
import ToolGrid from "../tools/tool-grid";

const SECTION_SIZE = 6;

type SectionState = {
  path: string;
  tools: ToolListItem[] | null;
  error: "network" | "other" | null;
};

/**
 * Loads the newest tools for one dashboard section (the API is newest-first;
 * the first page is cut to SECTION_SIZE). Keyed by path + a retry counter, so
 * a late answer for an old request is dropped.
 */
function useToolSection(path: string) {
  const { status, refresh } = useAuth();
  const [reload, setReload] = useState(0);
  const [state, setState] = useState<SectionState | null>(null);
  const key = `${path}#${reload}`;

  useEffect(() => {
    if (status !== "authenticated") {
      return;
    }
    let cancelled = false;
    api
      .get<Paginated<ToolListItem>>(path)
      .then((page) => {
        if (!cancelled) {
          setState({
            path: key,
            tools: page.data.slice(0, SECTION_SIZE),
            error: null,
          });
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        if (error instanceof UnauthenticatedError) {
          void refresh();
        } else {
          setState({
            path: key,
            tools: null,
            error: error instanceof TypeError ? "network" : "other",
          });
        }
      });
    return () => {
      cancelled = true;
    };
  }, [status, path, key, refresh]);

  const current = state?.path === key ? state : null;
  return { current, retry: () => setReload((count) => count + 1) };
}

function ToolSection({
  id,
  title,
  path,
  moreHref,
  moreLabel,
  emptyText,
}: {
  id: string;
  title: string;
  path: string;
  moreHref: string;
  moreLabel: string;
  emptyText: string;
}) {
  const { current, retry } = useToolSection(path);

  return (
    <section aria-labelledby={id} className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <h2 id={id} className="text-heading-02 text-text-primary">
          {title}
        </h2>
        {/* A plain text link (it navigates), so it has no padding and lines up with the heading when it wraps. */}
        <Link
          href={moreHref}
          className="focus-ring py-1 text-body-compact text-link hover:underline"
        >
          {moreLabel}
        </Link>
      </div>

      {current === null ? (
        <ToolGridSkeleton count={3} />
      ) : current.error ? (
        <ErrorBox network={current.error === "network"} onRetry={retry} />
      ) : current.tools && current.tools.length > 0 ? (
        <ToolGrid tools={current.tools} />
      ) : (
        <p className="text-body text-text-secondary">{emptyText}</p>
      )}
    </section>
  );
}

// Client Component: it reads the logged-in user from AuthProvider. The guest
// redirect (in useRequireAuth) is UX only; the backend is the security boundary.
export default function DashboardPage() {
  const { status, user } = useRequireAuth();

  if (status !== "authenticated" || !user) {
    return <Loading />;
  }

  const role = user.role.value;

  return (
    <div className="flex flex-col gap-12">
      <section
        aria-label={`Здравей, ${user.name}!`}
        className="flex flex-wrap items-center justify-between gap-4"
      >
        <div className="flex flex-wrap items-center gap-4">
          <h1 className="text-heading-03 font-light text-text-primary md:text-heading-04">
            Здравей, {user.name}!
          </h1>
          <RoleTag role={role}>{user.role.label}</RoleTag>
        </div>
        <Button size="lg" asChild>
          <Link href="/tools/new">Добави инструмент</Link>
        </Button>
      </section>

      <ToolSection
        id="for-my-role"
        title="За твоята роля"
        path={`/api/tools?role=${role}`}
        moreHref={`/tools?role=${role}`}
        moreLabel="Всички за ролята"
        emptyText="Още няма инструменти, препоръчани за твоята роля."
      />

      <ToolSection
        id="latest"
        title="Последно добавени"
        path="/api/tools"
        moreHref="/tools"
        moreLabel="Всички инструменти"
        emptyText="Още няма добавени инструменти."
      />
    </div>
  );
}
