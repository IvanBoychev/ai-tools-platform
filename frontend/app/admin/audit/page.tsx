import type { Metadata } from "next";
import { Suspense } from "react";

import { Loading } from "../../tools/status-views";
import AuditLog from "./audit-log";

export const metadata: Metadata = {
  title: "Одит лог | AI инструменти",
};

// AuditLog reads the filters (useSearchParams), which needs a Suspense boundary under cacheComponents.
export default function AuditPage() {
  return (
    <Suspense fallback={<Loading />}>
      <AuditLog />
    </Suspense>
  );
}
