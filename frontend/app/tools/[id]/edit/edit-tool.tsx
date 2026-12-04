"use client";

import { ArrowLeftIcon } from "lucide-react";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useEffect, useState } from "react";

import { useRequireAuth } from "@/app/use-require-auth";
import { api, ApiError, UnauthenticatedError } from "@/lib/api";
import type { Tool } from "@/lib/types";

import {
  ErrorBox,
  Forbidden,
  Loading,
  NotFound,
} from "../../status-views";
import ToolForm from "../../tool-form";

type LoadError = "not-found" | "network" | "other";

/** The outcome of one request, tagged with the request it belongs to. */
type LoadResult = {
  key: string;
  tool: Tool | null;
  error: LoadError | null;
};

function toLoadError(error: unknown): LoadError {
  if (error instanceof ApiError) {
    return error.status === 404 ? "not-found" : "other";
  }
  return "network";
}

export default function EditTool() {
  const { id } = useParams<{ id: string }>();
  const router = useRouter();
  const { status, refresh } = useRequireAuth();
  const [reload, setReload] = useState(0);
  const [result, setResult] = useState<LoadResult | null>(null);

  const validId = /^\d+$/.test(id);
  // Every load gets a new key, so the form restarts from fresh data. This also
  // matters when the hidden page is shown again (Cache Components).
  const [loads, setLoads] = useState(0);
  const key = `${id}#${reload}#${loads}`;

  // Cache Components: when the page is shown again, effects run again. Reload
  // the tool so the form never starts from stale data.
  useEffect(() => {
    if (status !== "authenticated" || !validId) {
      return;
    }
    let cancelled = false;
    api
      .get<Tool>(`/api/tools/${id}`)
      .then((tool) => {
        if (!cancelled) {
          setResult({ key: `${id}#${reload}`, tool, error: null });
          setLoads((count) => count + 1);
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
            key: `${id}#${reload}`,
            tool: null,
            error: toLoadError(error),
          });
        }
      });
    return () => {
      cancelled = true;
    };
  }, [status, id, validId, reload, refresh]);

  if (status !== "authenticated") {
    return <Loading />;
  }
  if (!validId) {
    return <NotFound />;
  }

  const current = result?.key === `${id}#${reload}` ? result : null;
  if (current === null) {
    return <Loading />;
  }
  if (current.error === "not-found") {
    return <NotFound />;
  }
  if (current.error !== null || current.tool === null) {
    return (
      <ErrorBox
        network={current.error === "network"}
        onRetry={() => setReload((count) => count + 1)}
      />
    );
  }

  const tool = current.tool;
  // The UI hides the button, but a direct URL still lands here: the backend
  // said "no" in `can.update`, and would answer 403 to the save anyway.
  if (!tool.can.update) {
    return <Forbidden />;
  }

  return (
    <div className="flex flex-col gap-4">
      <Link
        href={`/tools/${tool.id}`}
        className="focus-ring inline-flex items-center gap-2 self-start text-body-compact text-link hover:underline"
      >
        <ArrowLeftIcon aria-hidden className="size-4" />
        Към инструмента
      </Link>
      <ToolForm
        key={key}
        tool={tool}
        cancelHref={`/tools/${tool.id}`}
        onSaved={(saved) => router.replace(`/tools/${saved.id}`)}
      />
    </div>
  );
}
