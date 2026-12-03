import type { Metadata } from "next";
import { Suspense } from "react";

import ToolsBrowser from "./tools-browser";

export const metadata: Metadata = {
  title: "Инструменти | AI инструменти",
};

// ToolsBrowser reads the query string (useSearchParams), which needs a
// Suspense boundary under cacheComponents.
export default function ToolsPage() {
  return (
    <Suspense
      fallback={<p className="text-zinc-600 dark:text-zinc-400">Зареждане…</p>}
    >
      <ToolsBrowser />
    </Suspense>
  );
}
