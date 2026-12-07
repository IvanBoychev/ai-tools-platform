"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { InlineError } from "@/app/tools/status-views";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import {
  api,
  TooManyRequestsError,
  ValidationError,
} from "@/lib/api";
import { homeFor, tooManyRequestsMessage } from "@/lib/two-factor";
import type { LoginResponse } from "@/lib/types";

import TwoFactorChallenge from "./two-factor-challenge";

/** Maps an error thrown by the API client to a Bulgarian message. */
function errorMessage(error: unknown): string {
  if (error instanceof ValidationError) {
    // For login, a 422 means wrong credentials. The backend does not say
    // which part was wrong, and neither do we.
    return "Невалиден имейл или парола.";
  }
  if (error instanceof TooManyRequestsError) {
    return tooManyRequestsMessage(error);
  }
  return "Възникна грешка. Опитай отново.";
}

export default function LoginForm() {
  const router = useRouter();
  const { status, user, refresh } = useAuth();
  const [step, setStep] = useState<"credentials" | "challenge">("credentials");
  // Coming back from the challenge: the field named here takes the focus the vanished button had.
  const [focus, setFocus] = useState<"email" | "password" | null>(null);
  // The email typed in the password step, kept only while the challenge is open, so the form that
  // replaces it after a 2FA reset can offer it again. The password is never kept.
  const [email, setEmail] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  // Already logged in? Skip the form. With Cache Components this page can be
  // kept alive (hidden) by Activity, and the effect re-runs when it is shown.
  useEffect(() => {
    if (status === "authenticated" && user) {
      router.replace(homeFor(user));
    }
  }, [status, user, router]);

  // Cache Components keeps /login alive, hidden, with its state, and cleans effects up when it is
  // hidden. Leaving the page drops what it holds for a person: the typed email, the 2FA-reset alert
  // and an open challenge step, so a guest who comes back (or the next person on a shared computer)
  // starts with an empty form. Nothing else is kept: the password never was.
  useEffect(() => {
    return () => {
      setStep("credentials");
      setFocus(null);
      setEmail("");
      setError(null);
    };
  }, []);

  /** Both steps end here: read the user, reset this (possibly kept-alive) page, move on. */
  async function finishLogin(form: HTMLFormElement | null) {
    const current = await refresh();
    // Activity keeps this page's DOM alive after navigation, so clear the
    // typed password and the step explicitly.
    form?.reset();
    setStep("credentials");
    setFocus(null);
    setEmail("");
    router.replace(current ? homeFor(current) : "/dashboard");
  }

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);

    setPending(true);
    setError(null);
    try {
      const result = await api.post<LoginResponse>("/login", {
        email: data.get("email"),
        password: data.get("password"),
      });
      if (result?.two_factor) {
        // Right password, nobody is logged in yet: ask for the code. The password field leaves
        // the page with this form.
        setEmail(String(data.get("email") ?? ""));
        setStep("challenge");
        return;
      }
      await finishLogin(form);
    } catch (caught) {
      setError(errorMessage(caught));
    } finally {
      setPending(false);
    }
  }

  if (step === "challenge") {
    return (
      <TwoFactorChallenge
        onSuccess={() => finishLogin(null)}
        onBack={() => {
          setStep("credentials");
          setFocus("email");
          setEmail("");
          setError(null);
        }}
        onReset={() => {
          // The owner reset this account's 2FA after the password step: the same email logs in
          // again with the password alone, so keep it, leave the password empty and put the focus there.
          setStep("credentials");
          setFocus("password");
          setError("Двуфакторната защита е нулирана. Влез отново.");
        }}
      />
    );
  }

  // Submitting while the guest session probe (GET /api/user) is still running would fetch the
  // CSRF token before that response's Set-Cookie replaces the session: a 419 and a retry.
  // The form is usable once the probe has answered, so the token is always fetched after it.
  const probing = status === "loading";

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-6">
      {error && <InlineError>{error}</InlineError>}

      <Field label="Имейл">
        <Input
          type="email"
          name="email"
          autoComplete="email"
          defaultValue={email}
          required
          autoFocus={focus === "email"}
        />
      </Field>

      <Field label="Парола">
        <Input
          type="password"
          name="password"
          autoComplete="current-password"
          required
          autoFocus={focus === "password"}
        />
      </Field>

      <Button type="submit" size="lg" disabled={pending || probing}>
        {pending ? "Влизане…" : "Вход"}
      </Button>
    </form>
  );
}
