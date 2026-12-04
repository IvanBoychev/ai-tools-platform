import Link from "next/link";

import type { Paginated } from "@/lib/types";

const BUTTON_CLASS =
  "rounded-md border border-zinc-300 px-3 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-900";

/** Previous / next links for a Laravel page; `hrefForPage` builds the URL of a page. */
export default function Pagination({
  meta,
  hrefForPage,
}: {
  meta: Paginated<unknown>["meta"];
  hrefForPage: (page: number) => string;
}) {
  if (meta.last_page <= 1) {
    return null;
  }

  return (
    <nav aria-label="Страници" className="flex items-center justify-between gap-3">
      {meta.current_page > 1 ? (
        <Link href={hrefForPage(meta.current_page - 1)} className={BUTTON_CLASS}>
          ← Предишна
        </Link>
      ) : (
        <span />
      )}
      <span className="text-sm text-zinc-600 dark:text-zinc-400">
        Страница {meta.current_page} от {meta.last_page}
      </span>
      {meta.current_page < meta.last_page ? (
        <Link href={hrefForPage(meta.current_page + 1)} className={BUTTON_CLASS}>
          Следваща →
        </Link>
      ) : (
        <span />
      )}
    </nav>
  );
}
