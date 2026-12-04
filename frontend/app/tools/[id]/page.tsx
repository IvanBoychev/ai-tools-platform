import type { Metadata } from "next";
import { Suspense } from "react";

import { Loading } from "../status-views";
import ToolDetail from "./tool-detail";

export const metadata: Metadata = {
  title: "Инструмент | AI инструменти",
};

// ToolDetail reads the dynamic [id] param (useParams), which needs a Suspense
// boundary under cacheComponents.
export default function ToolDetailPage() {
  return (
    <Suspense fallback={<Loading />}>
      <ToolDetail />
    </Suspense>
  );
}
