import type { ToolListItem } from "@/lib/types";

import ToolCard from "./tool-card";

/** The cards grid, shared by /tools and /profile. `busy` dims it while a new page loads. */
export default function ToolGrid({
  tools,
  busy = false,
}: {
  tools: ToolListItem[];
  busy?: boolean;
}) {
  return (
    <div
      aria-busy={busy}
      className={`grid gap-4 sm:grid-cols-2 lg:grid-cols-3 ${busy ? "opacity-60" : ""}`}
    >
      {tools.map((tool) => (
        <ToolCard key={tool.id} tool={tool} />
      ))}
    </div>
  );
}
