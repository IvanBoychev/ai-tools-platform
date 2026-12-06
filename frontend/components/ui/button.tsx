import * as React from "react";
import { cva, type VariantProps } from "class-variance-authority";
import { Slot } from "radix-ui";

import { cn } from "@/lib/utils";

/**
 * Carbon-style button: square, text left-aligned, optional icon on the right.
 * At most ONE `primary` per view. Heights: 40 px (default), 48 px (lg, main CTAs).
 */
const buttonVariants = cva(
  "focus-ring inline-flex shrink-0 items-center justify-between gap-6 border border-transparent text-left text-body-compact whitespace-nowrap transition-colors duration-110 ease-productive select-none disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0",
  {
    variants: {
      variant: {
        primary:
          "focus-inset bg-interactive text-text-on-color hover:bg-interactive-hover",
        secondary:
          "border-border-strong bg-transparent text-text-primary hover:bg-layer-hover",
        ghost: "bg-transparent text-link hover:bg-layer-hover",
        danger: "focus-inset bg-danger text-text-on-color hover:brightness-90",
        // Carbon "danger ghost": quiet until hovered (destructive trigger buttons); it is a
        // filled button only while hovered, so the inset line only applies then.
        dangerGhost:
          "bg-transparent text-error hover:bg-danger hover:text-text-on-color hover:focus-inset",
      },
      size: {
        default: "h-10 px-4",
        lg: "h-12 px-4",
        // Icon-only button (needs an aria-label); content centred.
        icon: "size-10 justify-center px-0",
      },
    },
    defaultVariants: {
      variant: "primary",
      size: "default",
    },
  },
);

function Button({
  className,
  variant,
  size,
  asChild = false,
  type,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    /** Render the child element (e.g. a Next `Link`) instead of a <button>. */
    asChild?: boolean;
  }) {
  const Comp = asChild ? Slot.Root : "button";

  return (
    <Comp
      data-slot="button"
      // A <button> inside a form submits by default; make that explicit.
      type={asChild ? undefined : (type ?? "button")}
      className={cn(buttonVariants({ variant, size }), className)}
      {...props}
    />
  );
}

export { Button, buttonVariants };
