"use client";

import { useEffect, useState, type ReactNode } from "react";

import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
  AlertDialogTrigger,
} from "@/components/ui/alert-dialog";
import { Button } from "@/components/ui/button";

/**
 * A button that asks „are you sure?“ first (alertdialog: Radix focuses „Отказ“ and returns the
 * focus to the button). The dialog closes on confirm and `onConfirm` runs; its progress and
 * errors are shown by the page, not in the dialog. That way the password dialog (423) never
 * opens on top of this one.
 */
export default function ConfirmAction({
  label,
  ariaLabel,
  variant,
  title,
  description,
  confirmLabel,
  confirmVariant = "primary",
  disabled,
  onConfirm,
}: {
  label: string;
  /** Distinct name for the button when the same label repeats (rows of a table); starts with `label`. */
  ariaLabel?: string;
  variant: "secondary" | "dangerGhost";
  title: string;
  description: ReactNode;
  confirmLabel: string;
  confirmVariant?: "primary" | "danger";
  disabled: boolean;
  onConfirm: () => void;
}) {
  const [open, setOpen] = useState(false);

  // Cache Components keeps a visited page alive (hidden) with its state, and cleans effects up when
  // it is hidden: a confirmation left open (Back button) must not be waiting when the page returns.
  useEffect(() => {
    return () => setOpen(false);
  }, []);

  return (
    <AlertDialog open={open} onOpenChange={setOpen}>
      <AlertDialogTrigger asChild>
        <Button variant={variant} disabled={disabled} aria-label={ariaLabel}>
          {label}
        </Button>
      </AlertDialogTrigger>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>{title}</AlertDialogTitle>
          <AlertDialogDescription>{description}</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Отказ</AlertDialogCancel>
          <AlertDialogAction variant={confirmVariant} onClick={onConfirm}>
            {confirmLabel}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
