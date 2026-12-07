"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import { toast } from "sonner";

import { useAuth } from "@/app/auth-provider";
import { Button } from "@/components/ui/button";
import { Field, Textarea } from "@/components/ui/field";
import { api } from "@/lib/api";
import { COMMENT_MAX_LENGTH } from "@/lib/feedback";
import type { ToolComment } from "@/lib/types";

import { InlineError } from "../../status-views";
import { classifyFeedbackError } from "./errors";

/**
 * „Добави коментар“: a text area with a live counter (`n / 1000`, the same format as the reject
 * dialog) and „Публикувай“. The button is `secondary`: the tool page's one primary is „Към сайта“.
 * Errors are shown inline and the draft is always kept.
 */
export default function CommentForm({
  toolId,
  onCreated,
}: {
  toolId: number;
  onCreated: (comment: ToolComment) => void;
}) {
  const { refresh } = useAuth();
  const [body, setBody] = useState("");
  const [fieldError, setFieldError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const submitting = useRef(false);
  const textarea = useRef<HTMLTextAreaElement>(null);

  // Cache Components keeps a visited page alive (hidden) with its state, and cleans effects up when it is
  // hidden: a half-typed comment or an old error must not be waiting when the user comes back.
  useEffect(() => {
    return () => {
      setBody("");
      setFieldError(null);
      setFormError(null);
    };
  }, []);

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    if (submitting.current) {
      return;
    }
    if (body.trim() === "") {
      setFieldError("Напиши коментар.");
      textarea.current?.focus();
      return;
    }
    submitting.current = true;
    setBusy(true);
    setFieldError(null);
    setFormError(null);
    try {
      const created = await api.post<ToolComment>(
        `/api/tools/${toolId}/comments`,
        { body },
      );
      setBody("");
      toast.success("Коментарът е публикуван.");
      onCreated(created);
    } catch (caught) {
      const failure = classifyFeedbackError(caught, "comment-create");
      if (failure.kind === "unauthenticated") {
        void refresh();
      } else if (failure.kind === "invalid") {
        setFieldError(failure.text);
      } else if (failure.kind === "gone") {
        setFormError("Инструментът вече не е достъпен.");
      } else if (failure.kind === "message") {
        setFormError(failure.text);
      }
    } finally {
      submitting.current = false;
      setBusy(false);
      // The button was disabled while it ran: keep the keyboard user where they type.
      textarea.current?.focus();
    }
  }

  return (
    <form onSubmit={handleSubmit} noValidate className="flex flex-col gap-4">
      <Field
        label="Добави коментар"
        error={fieldError}
        helper={`${body.length} / ${COMMENT_MAX_LENGTH}`}
      >
        <Textarea
          ref={textarea}
          onBackground
          value={body}
          onChange={(event) => setBody(event.target.value)}
          maxLength={COMMENT_MAX_LENGTH}
          autoComplete="off"
        />
      </Field>
      {formError && <InlineError>{formError}</InlineError>}
      <Button type="submit" variant="secondary" disabled={busy} className="self-start">
        {busy ? "Публикуване…" : "Публикувай"}
      </Button>
    </form>
  );
}
