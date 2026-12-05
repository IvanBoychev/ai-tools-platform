import type { ToolListItem } from "@/lib/types";

import ToolCard from "./tool-card";

/**
 * The tiles grid (1 / 2 / 3 columns), shared by /tools, /dashboard and /profile. `busy` dims it
 * while a new page loads. Each tile shows its own review status tag when it has one (see ToolCard).
 */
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
      className={`grid gap-4 md:grid-cols-2 lg:grid-cols-3 ${busy ? "opacity-60" : ""}`}
    >
      {tools.map((tool) => (
        <ToolCard key={tool.id} tool={tool} />
      ))}
    </div>
  );
}
