import Link from "next/link";

export const LINK_BUTTON_CLASS =
  "rounded-md border border-zinc-300 px-3 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-900";

export function Loading() {
  return <p className="text-zinc-600 dark:text-zinc-400">Зареждане…</p>;
}

export function NotFound() {
  return (
    <div className="flex flex-col items-start gap-3">
      <h1 className="text-2xl font-semibold tracking-tight">
        Инструментът не е намерен.
      </h1>
      <Link href="/tools" className={LINK_BUTTON_CLASS}>
        ← Всички инструменти
      </Link>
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
  backLabel = "← Всички инструменти",
}: {
  title?: string;
  description?: string;
  backHref?: string;
  backLabel?: string;
}) {
  return (
    <div className="flex flex-col items-start gap-3">
      <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
      <p className="text-zinc-600 dark:text-zinc-400">{description}</p>
      <Link href={backHref} className={LINK_BUTTON_CLASS}>
        {backLabel}
      </Link>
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
    <div
      role="alert"
      className="flex flex-col items-start gap-3 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
    >
      {network ? "Няма връзка със сървъра." : "Възникна грешка. Опитай отново."}
      <button type="button" onClick={onRetry} className={LINK_BUTTON_CLASS}>
        Опитай отново
      </button>
    </div>
  );
}
