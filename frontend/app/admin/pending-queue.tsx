"use client";

import { ExternalLinkIcon } from "lucide-react";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect } from "react";

import { RoleTag } from "@/components/ui/tag";
import { formatDate } from "@/lib/format";
import { refreshPendingCount } from "@/lib/pending-count";
import type { AdminTool, Paginated } from "@/lib/types";

import Pagination from "../tools/pagination";
import { Loading } from "../tools/status-views";
import { LoadFailure } from "./admin-states";
import {
  ReviewButtons,
  ReviewMessages,
  reviewTarget,
  useToolReview,
} from "./review-actions";
import { useAdminData } from "./use-admin-data";

/** `?page=N`: missing or invalid values fall back to 1. */
function readPage(params: URLSearchParams): number {
  const page = Number.parseInt(params.get("page") ?? "", 10);
  return Number.isInteger(page) && page > 1 ? page : 1;
}

function hrefForPage(page: number): string {
  return page > 1 ? `/admin?page=${page}` : "/admin";
}

/** The approval queue: tools waiting for the owner's decision, with „Одобри“ and „Откажи“ on each. */
export default function PendingQueue() {
  const router = useRouter();
  const page = readPage(useSearchParams());
  const { authenticated, loading, data, error, reload } = useAdminData<
    Paginated<AdminTool>
  >(`/api/admin/tools?status=pending${page > 1 ? `&page=${page}` : ""}`);
  const review = useToolReview(reload);

  const empty = !loading && data !== null && data.data.length === 0;
  const currentPage = data?.meta.current_page ?? 1;

  // A page that was emptied by reviews (the last tool of page 2): go back one page.
  useEffect(() => {
    if (empty && currentPage > 1) {
      router.replace(hrefForPage(currentPage - 1), { scroll: false });
    }
  }, [empty, currentPage, router]);

  // The badge follows what this list just showed (others may have added tools meanwhile).
  useEffect(() => {
    if (!loading && data !== null) {
      void refreshPendingCount();
    }
  }, [loading, data]);

  if (!authenticated) {
    return <Loading />;
  }
  if (error !== null) {
    return <LoadFailure error={error} onRetry={reload} clearHref="/admin" />;
  }
  if (data === null) {
    return <Loading />;
  }

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-1">
        <h1 className="text-heading-03 text-text-primary">Чакащи инструменти</h1>
        <p className="text-body-compact text-text-secondary">
          Чакат решение: {data.meta.total}
        </p>
      </div>

      <ReviewMessages review={review} />

      {data.data.length === 0 ? (
        <p className="text-body text-text-secondary">
          Няма чакащи инструменти.
        </p>
      ) : (
        <>
          <ul
            aria-busy={loading}
            className={loading ? "opacity-60" : undefined}
          >
            {data.data.map((tool) => (
              <li
                key={tool.id}
                className="flex flex-col gap-4 border-b border-border-subtle bg-layer p-4 md:flex-row md:items-start md:justify-between"
              >
                <div className="flex min-w-0 flex-col gap-2">
                  <Link
                    href={`/tools/${tool.id}`}
                    className="focus-ring text-heading-01 break-words text-link hover:underline"
                  >
                    {tool.name}
                  </Link>
                  {/* Where the tool points: the owner should see it before deciding. The backend
                      validates it as http(s). A new tab, and `noopener noreferrer` so the page
                      cannot reach back and the address of this admin page is not sent along. */}
                  <a
                    href={tool.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="focus-ring inline-flex items-start gap-1 break-all text-body-compact text-link hover:underline"
                  >
                    {tool.url}
                    <ExternalLinkIcon aria-hidden className="mt-0.5 size-4 shrink-0" />
                    <span className="sr-only">(отваря се в нов раздел)</span>
                  </a>
                  <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-body-compact text-text-secondary">
                    {tool.creator ? (
                      <>
                        <span>{tool.creator.name}</span>
                        <RoleTag role={tool.creator.role.value}>
                          {tool.creator.role.label}
                        </RoleTag>
                      </>
                    ) : (
                      <span>Изтрит потребител</span>
                    )}
                  </div>
                  <p className="text-helper text-text-secondary">
                    {tool.categories.map((category) => category.name).join(", ")}
                    {" · "}
                    Обновен {formatDate(tool.updated_at)}
                  </p>
                </div>
                <ReviewButtons tool={reviewTarget(tool)} review={review} />
              </li>
            ))}
          </ul>
          <Pagination meta={data.meta} hrefForPage={hrefForPage} />
        </>
      )}
    </div>
  );
}
