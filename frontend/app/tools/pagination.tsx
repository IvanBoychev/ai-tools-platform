import Link from "next/link";

import { Button } from "@/components/ui/button";
import type { Paginated } from "@/lib/types";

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
    <nav aria-label="Страници" className="flex items-center justify-between gap-4">
      {meta.current_page > 1 ? (
        <Button variant="secondary" asChild>
          <Link href={hrefForPage(meta.current_page - 1)}>Предишна</Link>
        </Button>
      ) : (
        <span />
      )}
      <span className="text-body-compact text-text-secondary">
        Страница {meta.current_page} от {meta.last_page}
      </span>
      {meta.current_page < meta.last_page ? (
        <Button variant="secondary" asChild>
          <Link href={hrefForPage(meta.current_page + 1)}>Следваща</Link>
        </Button>
      ) : (
        <span />
      )}
    </nav>
  );
}
