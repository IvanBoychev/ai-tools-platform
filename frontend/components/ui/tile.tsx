import * as React from "react";
import Link from "next/link";

import { cn } from "@/lib/utils";

/** Static tile: a `layer` panel. Depth comes from layers, not shadows. */
function Tile({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="tile"
      className={cn("bg-layer p-4 text-text-primary", className)}
      {...props}
    />
  );
}

/**
 * Clickable tile: the WHOLE tile is one link, so put no other interactive
 * element inside it. No lift or shadow on hover, only a layer change.
 */
function ClickableTile({
  className,
  ...props
}: React.ComponentProps<typeof Link>) {
  return (
    <Link
      data-slot="clickable-tile"
      className={cn(
        "focus-ring block bg-layer p-4 text-text-primary transition-colors duration-110 ease-productive hover:bg-layer-hover",
        className,
      )}
      {...props}
    />
  );
}

export { ClickableTile, Tile };
