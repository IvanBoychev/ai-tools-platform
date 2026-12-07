"use client";

import { useEffect, useRef, useState } from "react";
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
import { api } from "@/lib/api";
import type { ToolComment } from "@/lib/types";

import { InlineError } from "../../status-views";
import { classifyFeedbackError } from "./errors";

/**
 * „Изтрий“ with a confirmation alertdialog (Carbon: a delete that cannot be undone asks for confirmation
 * and says what happens). Radix puts the focus on „Отказ“ and returns it to the trigger on close.
 * `moderation`: the owner deleting someone else's comment; the text says that it is written to the
 * audit log. Closed and reset whenever the hidden page is shown again.
 */
export default function DeleteComment({
  comment,
  authorName,
  moderation,
  onDeleted,
  onGone,
}: {
  comment: ToolComment;
  authorName: string;
  moderation: boolean;
  onDeleted: () => void;
  onGone: () => void;
}) {
  const { refresh } = useAuth();
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Blocks a second click in the same tick, before `pending` re-renders.
  const deleting = useRef(false);

  // Cache Components keeps a visited page alive (hidden): an open dialog must not be waiting for the user.
  useEffect(() => {
    return () => {
      setOpen(false);
      setError(null);
    };
  }, []);

  function handleOpenChange(next: boolean) {
    // The dialog cannot be dismissed (Escape, „Отказ“) while the request runs.
    if (pending) {
      return;
    }
    setError(null);
    setOpen(next);
  }

  async function handleDelete() {
    if (deleting.current) {
      return;
    }
    deleting.current = true;
    setPending(true);
    setError(null);
    try {
      await api.delete(`/api/comments/${comment.id}`);
      toast.success("Коментарът е изтрит.");
      setOpen(false);
      onDeleted();
    } catch (caught) {
      const failure = classifyFeedbackError(caught, "comment-delete");
      if (failure.kind === "unauthenticated") {
        void refresh();
      } else if (failure.kind === "gone") {
        setOpen(false);
        onGone(); // already gone: take the row out and say so
      } else if (failure.kind === "message" || failure.kind === "invalid") {
        setError(failure.text);
      }
    } finally {
      deleting.current = false;
      setPending(false);
    }
  }

  return (
    <AlertDialog open={open} onOpenChange={handleOpenChange}>
      <AlertDialogTrigger asChild>
        <Button variant="dangerGhost" aria-label={`Изтрий коментара от ${authorName}`}>
          Изтрий
        </Button>
      </AlertDialogTrigger>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Да изтрием ли коментара?</AlertDialogTitle>
          <AlertDialogDescription>
            {moderation
              ? `Коментарът на ${authorName} ще бъде изтрит окончателно. Изтриването се записва в одит лога.`
              : "Коментарът ще бъде изтрит окончателно."}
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
