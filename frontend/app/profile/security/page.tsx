import type { Metadata } from "next";
import { Suspense } from "react";

import { Loading } from "../../tools/status-views";
import SecurityView from "./security-view";

export const metadata: Metadata = {
  title: "Сигурност | AI инструменти",
};

// SecurityView reads the query string (?setup=1), which needs a Suspense
// boundary under cacheComponents.
export default function SecurityPage() {
  return (
    <Suspense fallback={<Loading />}>
      <SecurityView />
    </Suspense>
  );
}
