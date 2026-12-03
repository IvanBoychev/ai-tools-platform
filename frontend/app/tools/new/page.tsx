import type { Metadata } from "next";

import NewTool from "./new-tool";

export const metadata: Metadata = {
  title: "Нов инструмент | AI инструменти",
};

export default function NewToolPage() {
  return <NewTool />;
}
