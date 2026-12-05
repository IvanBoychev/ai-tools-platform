import { CircleAlertIcon, InfoIcon } from "lucide-react";
import Link from "next/link";
import type { ReactNode } from "react";

import { Button } from "@/components/ui/button";

export function Loading() {
  return (
    <p role="status" className="text-body-compact text-text-secondary">
      Зареждане…
    </p>
  );
}

/** Placeholder tiles with the same grid as ToolGrid while a list loads. */
export function ToolGridSkeleton({ count = 6 }: { count?: number }) {
  return (
    <div role="status">
      <span className="sr-only">Зареждане…</span>
      <div aria-hidden className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        {Array.from({ length: count }, (_, index) => (
          <div
            key={index}
            className="h-36 animate-pulse bg-layer motion-reduce:animate-none"
          />
        ))}
      </div>
    </div>
  );
}

/** Inline notification: icon + text (never colour alone), optional action below. */
export function InlineError({
  children,
  action,
}: {
  children: ReactNode;
  action?: ReactNode;
}) {
  return (
    <div
      role="alert"
      className="flex flex-col items-start gap-4 border-l-4 border-error bg-layer p-4"
    >
      <p className="flex items-start gap-2 text-body-compact text-text-primary">
        <CircleAlertIcon aria-hidden className="mt-px size-4 shrink-0 text-error" />
        <span>{children}</span>
      </p>
      {action}
    </div>
  );
}

/** Inline information (not an error): icon + text, an `interactive` stripe instead of `error`. */
export function InlineNotice({ children }: { children: ReactNode }) {
  return (
    <div className="flex items-start gap-2 border-l-4 border-interactive bg-layer p-4">
      <InfoIcon aria-hidden className="mt-px size-4 shrink-0 text-interactive" />
      <p className="text-body-compact text-text-primary">{children}</p>
    </div>
  );
}

export function NotFound() {
  return (
    <div className="flex flex-col items-start gap-4">
      <h1 className="text-heading-03 text-text-primary">
        Инструментът не е намерен.
      </h1>
      <Button variant="secondary" asChild>
        <Link href="/tools">Всички инструменти</Link>
      </Button>
    </div>
  );
}

/**
 * Shown when the backend says "no" (403, or `can.update` for the edit page).
 * The defaults are the edit-tool texts; other pages pass their own.
 */
export function Forbidden({
  title = "Нямаш права да редактираш този инструмент.",
  description = "Само създателят му и собственикът могат да го променят.",
  backHref = "/tools",
  backLabel = "Всички инструменти",
}: {
  title?: string;
  description?: string;
  backHref?: string;
  backLabel?: string;
}) {
  return (
    <div className="flex flex-col items-start gap-4">
      <h1 className="text-heading-03 text-text-primary">{title}</h1>
      <p className="text-body text-text-secondary">{description}</p>
      <Button variant="secondary" asChild>
        <Link href={backHref}>{backLabel}</Link>
      </Button>
    </div>
  );
}

export function ErrorBox({
  network,
  onRetry,
}: {
  network: boolean;
  onRetry: () => void;
}) {
  return (
    <InlineError
      action={
        <Button variant="secondary" onClick={onRetry}>
          Опитай отново
        </Button>
      }
    >
      {network ? "Няма връзка със сървъра." : "Възникна грешка. Опитай отново."}
    </InlineError>
  );
}
