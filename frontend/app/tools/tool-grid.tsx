import type { ToolListItem } from "@/lib/types";

import ToolCard from "./tool-card";

/**
 * The tiles grid (1 / 2 / 3 columns), shared by /tools, /dashboard and /profile. `busy` dims it
 * while a new page loads. A tile shows its own review status tag when the API sent one (see ToolCard);
 * only /profile (own tools in any status) ever gets such tools, the catalogue lists approved ones.
 */
export default function ToolGrid({
  tools,
  busy = false,
  headingLevel,
}: {
  tools: ToolListItem[];
  busy?: boolean;
  /** Level of the tile titles; see ToolCard. */
  headingLevel?: 2 | 3;
}) {
  return (
    <div
      aria-busy={busy}
      className={`grid gap-4 md:grid-cols-2 lg:grid-cols-3 ${busy ? "opacity-60" : ""}`}
    >
      {tools.map((tool) => (
        <ToolCard key={tool.id} tool={tool} headingLevel={headingLevel} />
      ))}
    </div>
  );
}
