import type { Metadata } from "next";
import { Suspense } from "react";

import EditTool from "./edit-tool";

export const metadata: Metadata = {
  title: "Редакция на инструмент | AI инструменти",
};

// EditTool reads the dynamic [id] param (useParams), which needs a Suspense
// boundary under cacheComponents.
export default function EditToolPage() {
  return (
    <Suspense
      fallback={<p className="text-zinc-600 dark:text-zinc-400">Зареждане…</p>}
    >
      <EditTool />
    </Suspense>
  );
}
