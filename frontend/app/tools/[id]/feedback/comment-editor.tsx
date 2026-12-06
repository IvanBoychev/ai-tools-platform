"use client";

import { useEffect, useRef, useState, type FormEvent, type KeyboardEvent } from "react";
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
 * Inline edit of one comment: „Редактирай“ swaps the text for this form. „Запази“ is `secondary`, „Отказ“
 * is `ghost` (Carbon: cancel = a secondary button or a link; the tool page's one primary is „Към сайта“).
 * Esc cancels too. Focus starts in the text area (cursor at the end); the row puts it back on
 * „Редактирай“ when the editor goes away.
 */
export default function CommentEditor({
  comment,
  onSaved,
  onCancel,
  onGone,
}: {
  comment: ToolComment;
  onSaved: (comment: ToolComment) => void;
  onCancel: () => void;
  /** 404: the comment is gone (deleted by someone else, or its tool was hidden). */
  onGone: () => void;
}) {
  const { refresh } = useAuth();
  const [body, setBody] = useState(comment.body);
  const [fieldError, setFieldError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const saving = useRef(false);
  const textarea = useRef<HTMLTextAreaElement>(null);

  useEffect(() => {
    const element = textarea.current;
    if (element) {
      element.focus();
      element.setSelectionRange(element.value.length, element.value.length);
    }
  }, []);

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    if (saving.current) {
      return;
    }
    if (body.trim() === "") {
      setFieldError("Напиши коментар.");
      textarea.current?.focus();
      return;
    }
    if (body === comment.body) {
      onCancel(); // nothing changed: nothing to send (and the comment must not become „редактиран“)
      return;
    }
    saving.current = true;
    setBusy(true);
    setFieldError(null);
    setFormError(null);
    try {
      const saved = await api.patch<ToolComment>(`/api/comments/${comment.id}`, {
        body,
      });
      toast.success("Коментарът е запазен.");
      onSaved(saved);
    } catch (caught) {
      const failure = classifyFeedbackError(caught, "comment-edit");
      if (failure.kind === "unauthenticated") {
        void refresh();
      } else if (failure.kind === "gone") {
        onGone();
      } else if (failure.kind === "invalid") {
        setFieldError(failure.text);
      } else if (failure.kind === "message") {
        setFormError(failure.text);
      }
      // The draft stays; the keyboard user stays where they type.
      textarea.current?.focus();
    } finally {
      saving.current = false;
      setBusy(false);
    }
  }

  function handleKeyDown(event: KeyboardEvent) {
    if (event.key === "Escape" && !saving.current) {
      event.preventDefault();
      onCancel();
    }
  }

  return (
    <form
      onSubmit={handleSubmit}
      onKeyDown={handleKeyDown}
      noValidate
      className="flex flex-col gap-4"
    >
      <Field
        label="Редактирай коментара"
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
      <div className="flex flex-wrap gap-2">
        <Button type="submit" variant="secondary" disabled={busy}>
          {busy ? "Запазване…" : "Запази"}
        </Button>
        <Button variant="ghost" disabled={busy} onClick={onCancel}>
          Отказ
        </Button>
      </div>
    </form>
  );
}
