import type { Metadata } from "next";
import { Suspense } from "react";

import { Loading } from "./status-views";
import ToolsBrowser from "./tools-browser";

export const metadata: Metadata = {
  title: "Инструменти | AI инструменти",
};

// ToolsBrowser reads the query string (useSearchParams), which needs a
// Suspense boundary under cacheComponents.
export default function ToolsPage() {
  return (
    <Suspense fallback={<Loading />}>
      <ToolsBrowser />
    </Suspense>
  );
}
