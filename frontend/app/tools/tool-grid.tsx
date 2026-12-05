import type { ToolListItem } from "@/lib/types";

import ToolCard from "./tool-card";

/**
 * The tiles grid (1 / 2 / 3 columns), shared by /tools, /dashboard and /profile. `busy` dims it
 * while a new page loads; `showStatus` adds the review status tag to each tile.
 */
export default function ToolGrid({
  tools,
  busy = false,
  showStatus = false,
}: {
  tools: ToolListItem[];
  busy?: boolean;
  showStatus?: boolean;
}) {
  return (
    <div
      aria-busy={busy}
      className={`grid gap-4 md:grid-cols-2 lg:grid-cols-3 ${busy ? "opacity-60" : ""}`}
    >
      {tools.map((tool) => (
        <ToolCard key={tool.id} tool={tool} showStatus={showStatus} />
      ))}
    </div>
  );
}
