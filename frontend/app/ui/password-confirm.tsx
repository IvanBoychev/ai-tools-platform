"use client";

import { useCallback, useEffect, useRef, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { InlineError } from "@/app/tools/status-views";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Field, Input } from "@/components/ui/field";
import {
  api,
  configureApiHandlers,
  TooManyRequestsError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";
import { tooManyRequestsMessage } from "@/lib/two-factor";

type Waiting = { promise: Promise<boolean>; resolve: (confirmed: boolean) => void };

function errorMessage(error: unknown): string {
  if (error instanceof ValidationError) {
    return "Грешна парола.";
  }
  if (error instanceof TooManyRequestsError) {
    return tooManyRequestsMessage(error);
  }
  return "Възникна грешка. Опитай отново.";
}

/**
 * The one place that answers a 423 (Fortify `password.confirm`, D9): it registers itself as
 * `confirmPassword` in `lib/api.ts`, shows a password dialog, sends `POST /user/confirm-password`
 * and tells the waiting request to retry (true) or give up (false). Several requests that get a
 * 423 at the same time share one dialog. Mounted once in the root layout.
 */
export default function PasswordConfirmHost() {
  const { refresh } = useAuth();
  const [open, setOpen] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const waiting = useRef<Waiting | null>(null);

  const ask = useCallback((): Promise<boolean> => {
    if (waiting.current === null) {
      let resolve!: (confirmed: boolean) => void;
      const promise = new Promise<boolean>((done) => {
        resolve = done;
      });
      waiting.current = { promise, resolve };
      setError(null);
      setOpen(true);
    }
    return waiting.current.promise;
  }, []);

  useEffect(() => configureApiHandlers({ confirmPassword: ask }), [ask]);

  function settle(confirmed: boolean) {
    waiting.current?.resolve(confirmed);
    waiting.current = null;
    setOpen(false);
    setPending(false);
    setError(null);
  }

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const password = new FormData(event.currentTarget).get("password");

    setPending(true);
    setError(null);
    try {
      await api.post("/user/confirm-password", { password });
      settle(true);
    } catch (caught) {
      if (caught instanceof UnauthenticatedError) {
        // The session is gone: give up; the pages send the visitor to /login.
        settle(false);
        void refresh();
        return;
      }
      setError(errorMessage(caught));
      setPending(false);
    }
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        // Not dismissible while the request runs. The typed password disappears with the
        // content (Radix unmounts it), so nothing stays in the hidden page.
        if (!next && !pending) {
          settle(false);
        }
      }}
    >
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Потвърди паролата</DialogTitle>
          <DialogDescription>
            Това действие е чувствително. Въведи паролата си, за да продължиш.
          </DialogDescription>
        </DialogHeader>

        <form onSubmit={handleSubmit} className="flex flex-col gap-4">
          {error && <InlineError>{error}</InlineError>}

          <Field label="Парола">
            <Input
              type="password"
              name="password"
              autoComplete="current-password"
              required
              autoFocus
            />
          </Field>

          <DialogFooter>
            <Button
              variant="secondary"
              disabled={pending}
              onClick={() => settle(false)}
            >
              Отказ
            </Button>
            <Button type="submit" disabled={pending}>
              {pending ? "Проверка…" : "Потвърди"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
