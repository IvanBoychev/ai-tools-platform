"use client";

import { useRouter } from "next/navigation";
import { useRef, useState } from "react";
import { toast } from "sonner";

import { useAuth } from "@/app/auth-provider";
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
import { api, ApiError, UnauthenticatedError } from "@/lib/api";

import { InlineError } from "../status-views";

/**
 * „Изтрий“ with a confirmation alertdialog. Radix puts the focus on „Отказ“
 * when it opens and returns it to the trigger when it closes.
 */
export default function DeleteTool({
  toolId,
  toolName,
}: {
  toolId: number;
  toolName: string;
}) {
  const router = useRouter();
  const { refresh } = useAuth();
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Blocks a second click in the same tick, before `pending` re-renders.
  const deleting = useRef(false);

  function handleOpenChange(next: boolean) {
    // The dialog cannot be dismissed (Escape, „Отказ“) while the request runs.
    if (pending) {
      return;
    }
    // Cache Components keeps this page alive: start every opening clean.
    setError(null);
    setOpen(next);
  }

  function finish() {
    toast.success("Инструментът е изтрит.");
    router.replace("/tools");
    // The hidden page must not keep an open dialog or a stuck "pending".
    setOpen(false);
    setPending(false);
    deleting.current = false;
  }

  async function handleDelete() {
    if (deleting.current) {
      return;
    }
    deleting.current = true;
    setPending(true);
    setError(null);
    try {
      await api.delete(`/api/tools/${toolId}`);
      finish();
      return;
    } catch (caught) {
      if (caught instanceof UnauthenticatedError) {
        void refresh();
      } else if (caught instanceof ApiError && caught.status === 404) {
        finish(); // already gone
        return;
      } else if (caught instanceof ApiError && caught.status === 403) {
        setError("Нямаш права да изтриеш този инструмент.");
      } else if (caught instanceof ApiError) {
        setError("Възникна грешка. Опитай отново.");
      } else {
        setError("Няма връзка със сървъра.");
      }
      deleting.current = false;
      setPending(false);
    }
  }

  return (
    <AlertDialog open={open} onOpenChange={handleOpenChange}>
      <AlertDialogTrigger asChild>
        <Button variant="dangerGhost">Изтрий</Button>
      </AlertDialogTrigger>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Да изтрием ли „{toolName}“?</AlertDialogTitle>
          <AlertDialogDescription>
            Инструментът и снимките му ще бъдат изтрити окончателно.
          </AlertDialogDescription>
        </AlertDialogHeader>
        {error && <InlineError>{error}</InlineError>}
        <AlertDialogFooter>
          <AlertDialogCancel disabled={pending}>Отказ</AlertDialogCancel>
          <AlertDialogAction
            variant="danger"
            disabled={pending}
            onClick={(event) => {
              // Radix would close the dialog; it closes only after success.
              event.preventDefault();
              void handleDelete();
            }}
          >
            {pending ? "Изтриване…" : "Изтрий"}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
