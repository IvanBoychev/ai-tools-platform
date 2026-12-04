import type { Metadata } from "next";
import { Suspense } from "react";

import { Loading } from "../../status-views";
import EditTool from "./edit-tool";

export const metadata: Metadata = {
  title: "Редакция на инструмент | AI инструменти",
};

// EditTool reads the dynamic [id] param (useParams), which needs a Suspense
// boundary under cacheComponents.
export default function EditToolPage() {
  return (
    <Suspense fallback={<Loading />}>
      <EditTool />
    </Suspense>
  );
}
