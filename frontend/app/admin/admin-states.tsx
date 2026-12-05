import Link from "next/link";

import { Button } from "@/components/ui/button";

import { ErrorBox, Forbidden, InlineError } from "../tools/status-views";
import type { LoadError } from "./use-admin-data";

/** What a non-owner sees on every admin page (the API answered 403). */
export function AdminForbidden() {
  return (
    <Forbidden
      title="Нямаш достъп до тази страница."
      description="Администрацията е само за собственика."
      backHref="/dashboard"
      backLabel="Към таблото"
    />
  );
}

/**
 * The failed-load views shared by the admin pages. `clearHref`: where „Изчисти филтрите“ goes
 * for a hand-edited filter in the URL (422).
 */
export function LoadFailure({
  error,
  onRetry,
  clearHref,
}: {
  error: LoadError;
  onRetry: () => void;
  clearHref?: string;
}) {
  if (error === "forbidden") {
    return <AdminForbidden />;
  }
  if (error === "invalid") {
    return (
      <InlineError
        action={
          clearHref ? (
            <Button variant="ghost" asChild>
              <Link href={clearHref}>Изчисти филтрите</Link>
            </Button>
          ) : undefined
        }
      >
        Невалиден филтър в адреса.
      </InlineError>
    );
  }
  return <ErrorBox network={error === "network"} onRetry={onRetry} />;
}
