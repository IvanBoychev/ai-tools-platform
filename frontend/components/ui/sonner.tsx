"use client";

import { useTheme } from "next-themes";
import { Toaster as Sonner, type ToasterProps } from "sonner";
import {
  CircleCheckIcon,
  InfoIcon,
  TriangleAlertIcon,
  OctagonXIcon,
  Loader2Icon,
} from "lucide-react";

/**
 * Toasts: floating layer with the shadow token, square corners, our colours.
 * Carbon (notification usage page): toasts slide in from the TOP RIGHT, "should always be easily
 * dismissed" (close button) and may time out. The offset keeps them below the 48 px top bar, so
 * they never cover the user menu. Error toasts that carry an instruction use `duration: Infinity`
 * and stay until closed, so the close button must be reachable by keyboard: Alt+T focuses the
 * toast region (Sonner's hotkey), then Tab (docs/carbon-audit.md, S2).
 */
const Toaster = ({ ...props }: ToasterProps) => {
  const { theme = "system" } = useTheme();

  return (
    <Sonner
      theme={theme as ToasterProps["theme"]}
      position="top-right"
      offset={{ top: 56, right: 16 }}
      mobileOffset={{ top: 56, right: 16, left: 16 }}
      closeButton
      containerAriaLabel="Известия"
      className="toaster group"
      icons={{
        success: <CircleCheckIcon className="size-4 text-success" aria-hidden />,
        info: <InfoIcon className="size-4" aria-hidden />,
        warning: <TriangleAlertIcon className="size-4" aria-hidden />,
        error: <OctagonXIcon className="size-4 text-error" aria-hidden />,
        loading: <Loader2Icon className="size-4 animate-spin" aria-hidden />,
      }}
      style={
        {
          "--normal-bg": "var(--layer)",
          "--normal-text": "var(--text-primary)",
          "--normal-border": "var(--border-subtle)",
          "--border-radius": "0px",
        } as React.CSSProperties
      }
      toastOptions={{
        closeButtonAriaLabel: "Затвори известието",
        classNames: {
          toast: "shadow-floating text-body-compact",
        },
      }}
      {...props}
    />
  );
};

export { Toaster };
