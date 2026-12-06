"use client";

import { useEffect, useState, type FormEvent } from "react";
import { toast } from "sonner";

import { useAuth } from "@/app/auth-provider";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Field, Textarea } from "@/components/ui/field";
import {
  api,
  ApiError,
  PasswordConfirmationCancelledError,
  TwoFactorRequiredError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";
import { refreshPendingCount } from "@/lib/pending-count";
import type { AdminTool, ToolStatusValue } from "@/lib/types";

import { InlineError, InlineNotice } from "../tools/status-views";

/** What a review needs to know about a tool: `updated_at` is the version the owner is looking at. */
export type ReviewTarget = {
  id: number;
  name: string;
  updated_at: string;
  status: ToolStatusValue;
};

/** A row of the admin API as a review target. */
export function reviewTarget(tool: AdminTool): ReviewTarget {
  return {
    id: tool.id,
    name: tool.name,
    updated_at: tool.updated_at,
    status: tool.status.value,
  };
}

/** `done`: the review went through. `stale`: the screen was out of date (409 / 422 / 404): reloaded. `failed`: nothing changed. */
export type ReviewOutcome = "done" | "stale" | "failed";

export const REASON_MAX_LENGTH = 500;

/**
 * Approve and reject for the owner, shared by the queue and the tool page.
 *
 * Both send `updated_at` (the version of the tool as the owner saw it). The API answers 409 if the
 * tool was edited since; the code reacts to the status, never to the message. Then `onChanged`
 * reloads what is on screen (so the next try sends the new version) and the owner is told that the
 * tool was edited meanwhile. 422 (already decided elsewhere) and 404 (deleted) reload too.
 */
export function useToolReview(onChanged: () => void) {
  const { refresh } = useAuth();
  const [busyId, setBusyId] = useState<number | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  // A notice or error belongs to the visit that caused it: drop them when the page is hidden.
  useEffect(() => {
    return () => {
      setNotice(null);
      setError(null);
    };
  }, []);

  async function send(
    tool: ReviewTarget,
    action: "approve" | "reject",
    body: Record<string, string>,
    doneMessage: string,
  ): Promise<ReviewOutcome> {
    setBusyId(tool.id);
    setNotice(null);
    setError(null);
    try {
      await api.post<AdminTool>(`/api/admin/tools/${tool.id}/${action}`, {
        ...body,
        updated_at: tool.updated_at,
      });
      toast.success(doneMessage);
      onChanged();
      return "done";
    } catch (caught) {
      if (
        caught instanceof PasswordConfirmationCancelledError ||
        caught instanceof TwoFactorRequiredError
      ) {
        return "failed"; // nothing happened / the global handler is moving the user
      }
      if (caught instanceof UnauthenticatedError) {
        void refresh();
        return "failed";
      }
      if (caught instanceof ApiError && caught.status === 409) {
        setNotice(
          `Инструментът „${tool.name}“ е променен, докато го преглеждаше. Прегледай промените и реши отново.`,
        );
        onChanged();
        return "stale";
      }
      if (caught instanceof ApiError && caught.status === 404) {
        setNotice(`Инструментът „${tool.name}“ вече не съществува.`);
        onChanged();
        return "stale";
      }
      if (caught instanceof ValidationError) {
        // e.g. „Инструментът вече е одобрен.“ (decided in another tab): the screen is out of date.
        setError(
          caught.errors.status?.[0] ?? caught.errors.reason?.[0] ?? caught.message,
        );
        onChanged();
        return "stale";
      }
      setError(
        caught instanceof ApiError
          ? "Възникна грешка. Опитай отново."
          : "Няма връзка със сървъра.",
      );
      return "failed";
    } finally {
      setBusyId(null);
      void refreshPendingCount();
    }
  }

  return {
    busyId,
    notice,
    error,
    approve: (tool: ReviewTarget) =>
      send(tool, "approve", {}, "Инструментът е одобрен."),
    reject: (tool: ReviewTarget, reason: string) =>
      send(tool, "reject", { reason }, "Инструментът е отказан."),
  };
}

export type ToolReview = ReturnType<typeof useToolReview>;

/**
 * The outcome messages of a review. The status region exists before it has text, so screen
 * readers announce the notice when it appears.
 */
export function ReviewMessages({ review }: { review: ToolReview }) {
  return (
    <>
      <div role="status" data-testid="review-notice">
        {review.notice && <InlineNotice>{review.notice}</InlineNotice>}
      </div>
      {review.error && <InlineError>{review.error}</InlineError>}
    </>
  );
}

/** „Откажи“: a dialog that asks for the reason (required, up to 500 characters, with a counter). */
function RejectDialog({
  tool,
  busy,
  onReject,
}: {
  tool: ReviewTarget;
  busy: boolean;
  onReject: (reason: string) => Promise<ReviewOutcome>;
}) {
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState("");
  const [error, setError] = useState<string | null>(null);

  // Cache Components keeps a visited page alive (hidden) with its state, and cleans effects up when
  // it is hidden: a dialog left open (Back button) or a half-typed reason must not come back.
  useEffect(() => {
    return () => {
      setOpen(false);
      setReason("");
      setError(null);
    };
  }, []);

  // The form is also cleared explicitly when the dialog closes.
  function handleOpenChange(next: boolean) {
    setOpen(next);
    if (!next) {
      setReason("");
      setError(null);
    }
  }

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    const trimmed = reason.trim();
    if (trimmed === "") {
      setError("Въведи причина за отказа.");
      return;
    }
    setError(null);
    const outcome = await onReject(trimmed);
    if (outcome !== "failed") {
      handleOpenChange(false);
    }
  }

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogTrigger asChild>
        <Button
          variant="dangerGhost"
          disabled={busy}
          aria-label={`Откажи ${tool.name}`}
        >
          Откажи
        </Button>
      </DialogTrigger>
      <DialogContent>
        <form onSubmit={handleSubmit} noValidate className="grid gap-4">
          <DialogHeader>
            <DialogTitle>Отказ на инструмент</DialogTitle>
            <DialogDescription>
              „{tool.name}“ няма да се вижда от другите. Авторът ще види причината.
            </DialogDescription>
          </DialogHeader>
          <Field
            label="Причина за отказа"
            error={error}
            helper={`${reason.length} / ${REASON_MAX_LENGTH}`}
          >
            <Textarea
              value={reason}
              onChange={(event) => setReason(event.target.value)}
              maxLength={REASON_MAX_LENGTH}
              required
              autoComplete="off"
            />
          </Field>
          <DialogFooter>
            <DialogClose asChild>
              <Button variant="secondary">Отказ</Button>
            </DialogClose>
            <Button type="submit" variant="danger" disabled={busy}>
              Откажи инструмента
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

/**
 * The review buttons that fit the tool's status (D4): pending → both, rejected → approve,
 * approved → reject (a takedown). Neither is the primary button of its page.
 */
export function ReviewButtons({
  tool,
  review,
}: {
  tool: ReviewTarget;
  review: ToolReview;
}) {
  const busy = review.busyId === tool.id;

  return (
    <div className="flex flex-wrap gap-2">
      {tool.status !== "approved" && (
        <Button
          variant="secondary"
          disabled={busy}
          aria-label={`Одобри ${tool.name}`}
          onClick={() => void review.approve(tool)}
        >
          Одобри
        </Button>
      )}
      {tool.status !== "rejected" && (
        <RejectDialog
          tool={tool}
          busy={busy}
          onReject={(reason) => review.reject(tool, reason)}
        />
      )}
    </div>
  );
}
