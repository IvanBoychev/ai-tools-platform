"use client";

import { useEffect, useId, useRef, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { Button } from "@/components/ui/button";
import { api, ApiError } from "@/lib/api";
import type { Paginated, ToolComment } from "@/lib/types";

import { ErrorBox, InlineError, Loading } from "../../status-views";
import CommentForm from "./comment-form";
import CommentItem from "./comment-item";
import { classifyFeedbackError } from "./errors";

type ListState = {
  items: ToolComment[];
  /** All comments of the tool (the paginator's total), not only the loaded ones. */
  total: number;
  hasMore: boolean;
  /** The last page that was loaded. */
  page: number;
};

function toListState(page: Paginated<ToolComment>): ListState {
  return {
    items: page.data,
    total: page.meta.total,
    hasMore: page.meta.current_page < page.meta.last_page,
    page: page.meta.current_page,
  };
}

/**
 * The comments of one tool: the form, then the list (newest first, 20 per page) with „Покажи още“.
 * Page 1 is loaded when the section is shown (and again when a hidden page is shown again);
 * „Покажи още“ appends the next page without duplicates, because a new comment shifts the pages.
 */
export default function CommentsPanel({ toolId }: { toolId: number }) {
  const { refresh } = useAuth();
  const headingId = useId();
  const [reload, setReload] = useState(0);
  const [list, setList] = useState<ListState | null>(null);
  const [loadError, setLoadError] = useState<"network" | "other" | null>(null);
  const [loadingMore, setLoadingMore] = useState(false);
  const [moreError, setMoreError] = useState<string | null>(null);
  // The row that takes the focus once „Покажи още“ is gone (nothing left to load).
  const pendingFocus = useRef<number | null>(null);

  useEffect(() => {
    let cancelled = false;
    api
      .get<Paginated<ToolComment>>(`/api/tools/${toolId}/comments?page=1`)
      .then((page) => {
        if (!cancelled) {
          setList(toListState(page));
          setLoadError(null);
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        const failure = classifyFeedbackError(error, "comment-list");
        if (failure.kind === "unauthenticated") {
          void refresh();
        } else if (failure.kind !== "silent") {
          setLoadError(error instanceof ApiError ? "other" : "network");
        }
      });
    return () => {
      cancelled = true;
    };
  }, [toolId, reload, refresh]);

  // What belongs to one visit (see the form): a „Покажи още“ error does not wait in a hidden page.
  useEffect(() => {
    return () => {
      setMoreError(null);
      setLoadingMore(false);
    };
  }, []);

  useEffect(() => {
    if (pendingFocus.current !== null) {
      document.getElementById(`comment-${pendingFocus.current}`)?.focus();
      pendingFocus.current = null;
    }
  }, [list]);

  function handleCreated(comment: ToolComment) {
    setList((previous) =>
      previous === null
        ? previous
        : {
            ...previous,
            items: [
              comment,
              ...previous.items.filter((item) => item.id !== comment.id),
            ],
            total: previous.total + 1,
          },
    );
  }

  async function loadMore() {
    // `aria-disabled`, not `disabled`: a disabled button drops the keyboard focus.
    if (list === null || !list.hasMore || loadingMore) {
      return;
    }
    setLoadingMore(true);
    setMoreError(null);
    try {
      const page = await api.get<Paginated<ToolComment>>(
        `/api/tools/${toolId}/comments?page=${list.page + 1}`,
      );
      const known = new Set(list.items.map((item) => item.id));
      const firstNew = page.data.find((item) => !known.has(item.id));
      const next = toListState(page);
      if (!next.hasMore && firstNew) {
        pendingFocus.current = firstNew.id;
      }
      setList((previous) => {
        const base = previous ?? list;
        const have = new Set(base.items.map((item) => item.id));
        return {
          ...next,
          items: [
            ...base.items,
            ...page.data.filter((item) => !have.has(item.id)),
          ],
        };
      });
    } catch (caught) {
      const failure = classifyFeedbackError(caught, "comment-list");
      if (failure.kind === "unauthenticated") {
        void refresh();
      } else if (failure.kind === "gone") {
        setMoreError("Инструментът вече не е достъпен.");
      } else if (failure.kind === "message" || failure.kind === "invalid") {
        setMoreError(failure.text);
      }
    } finally {
      setLoadingMore(false);
    }
  }

  return (
    <div className="flex flex-col gap-6">
      <h3 id={headingId} className="text-heading-01 text-text-primary">
        Коментари
      </h3>

      <CommentForm toolId={toolId} onCreated={handleCreated} />

      {list === null ? (
        loadError ? (
          <ErrorBox
            network={loadError === "network"}
            onRetry={() => {
              setLoadError(null);
              setReload((count) => count + 1);
            }}
          />
        ) : (
          <Loading />
        )
      ) : list.items.length === 0 ? (
        <p className="text-body text-text-secondary">
          Още няма коментари. Бъди първият.
        </p>
      ) : (
        <div className="flex flex-col gap-4">
          <ul
            aria-labelledby={headingId}
            aria-busy={loadingMore}
            className="flex flex-col border-t border-border-subtle"
          >
            {list.items.map((comment) => (
              <CommentItem key={comment.id} comment={comment} />
            ))}
          </ul>

          {/* A live region that exists before it has text, so the count is announced when it appears. */}
          <p role="status" className="text-helper text-text-secondary">
            {list.hasMore && `Показани: ${list.items.length} от ${list.total}`}
          </p>
          {list.hasMore && (
            <Button
              variant="ghost"
              aria-disabled={loadingMore}
              onClick={() => void loadMore()}
              className="self-start aria-disabled:pointer-events-none aria-disabled:opacity-50"
            >
              {loadingMore ? "Зареждане…" : "Покажи още"}
            </Button>
          )}
          {moreError && <InlineError>{moreError}</InlineError>}
        </div>
      )}
    </div>
  );
}
