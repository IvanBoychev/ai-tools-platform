import type { Metadata } from "next";
import { Suspense } from "react";

import { Loading } from "../tools/status-views";
import PendingQueue from "./pending-queue";

export const metadata: Metadata = {
  title: "Чакащи инструменти | AI инструменти",
};

// PendingQueue reads ?page= (useSearchParams), which needs a Suspense boundary under cacheComponents.
export default function AdminPage() {
  return (
    <Suspense fallback={<Loading />}>
      <PendingQueue />
    </Suspense>
  );
}
