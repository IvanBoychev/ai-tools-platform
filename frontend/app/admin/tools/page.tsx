import type { Metadata } from "next";
import { Suspense } from "react";

import { Loading } from "../../tools/status-views";
import AdminTools from "./admin-tools";

export const metadata: Metadata = {
  title: "Всички инструменти | AI инструменти",
};

// AdminTools reads the filters (useSearchParams), which needs a Suspense boundary under cacheComponents.
export default function AdminToolsPage() {
  return (
    <Suspense fallback={<Loading />}>
      <AdminTools />
    </Suspense>
  );
}
