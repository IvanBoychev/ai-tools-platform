"use client";

import { useState } from "react";

import { InlineError } from "@/app/tools/status-views";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import {
  api,
  ApiError,
  TooManyRequestsError,
  ValidationError,
} from "@/lib/api";
import { tooManyRequestsMessage, TWO_FACTOR_RESET_CODE } from "@/lib/two-factor";

/**
 * ALL second-step handling lives here (spec D2): a method is one entry of `METHODS`. Adding
 * email OTP later means one more entry (its `field`, texts and input hints), nothing else:
 * the switch below lists every method except the current one.
 */
type MethodKey = "totp" | "recovery";

type Method = {
  /** Name of the field in `POST /two-factor-challenge`. */
  field: "code" | "recovery_code";
  label: string;
  help: string;
  invalid: string;
  /** Text of the button that switches TO this method. */
  switchLabel: string;
  inputMode?: "numeric";
  autoComplete?: string;
  /** TOTP codes are often pasted with a space ("123 456"); recovery codes are not. */
  normalize: (value: string) => string;
};

const METHODS: Record<MethodKey, Method> = {
  totp: {
    field: "code",
    label: "Код за удостоверяване",
    help: "Въведи 6-цифрения код от приложението за удостоверяване.",
    invalid: "Невалиден код.",
    switchLabel: "Използвай приложение за удостоверяване",
    inputMode: "numeric",
    autoComplete: "one-time-code",
    normalize: (value) => value.replace(/\s/g, ""),
  },
  recovery: {
    field: "recovery_code",
    label: "Код за възстановяване",
    help: "Въведи един от кодовете за възстановяване. Всеки код може да се използва само веднъж.",
    invalid: "Невалиден код за възстановяване.",
    switchLabel: "Използвай код за възстановяване",
    normalize: (value) => value.trim(),
  },
};

const METHOD_KEYS = Object.keys(METHODS) as MethodKey[];

type Props = {
  /** The challenge was passed: the user is logged in now. */
  onSuccess: () => Promise<void>;
  /** Back to the email + password step. */
  onBack: () => void;
  /** The owner reset this user's 2FA after the password step (409): the challenge is over. */
  onReset: () => void;
};

export default function TwoFactorChallenge({
  onSuccess,
  onBack,
  onReset,
}: Props) {
  const [methodKey, setMethodKey] = useState<MethodKey>("totp");
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);
  const method = METHODS[methodKey];

  function switchTo(next: MethodKey) {
    setMethodKey(next);
    setError(null);
  }

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const value = method.normalize(
      String(new FormData(event.currentTarget).get(method.field) ?? ""),
    );

    setPending(true);
    setError(null);
    try {
      await api.post("/two-factor-challenge", { [method.field]: value });
      await onSuccess();
    } catch (caught) {
      if (
        caught instanceof ApiError &&
        caught.status === 409 &&
        caught.code === TWO_FACTOR_RESET_CODE
      ) {
        // Not a wrong code: there is nothing to type a code for any more. The parent shows the login form.
        onReset();
        return;
      }
      if (caught instanceof ValidationError) {
        setError(method.invalid);
      } else if (caught instanceof TooManyRequestsError) {
        setError(tooManyRequestsMessage(caught));
      } else {
        setError("Възникна грешка. Опитай отново.");
      }
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-2">
        <h2 className="text-heading-02 text-text-primary">
          Двуфакторна проверка
        </h2>
        <p className="text-body-compact text-text-secondary">{method.help}</p>
      </div>

      {/* `key`: switching the method gives a fresh, empty field. */}
      <form
        key={methodKey}
        onSubmit={handleSubmit}
        className="flex flex-col gap-6"
      >
        {error && <InlineError>{error}</InlineError>}

        <Field label={method.label}>
          <Input
            type="text"
            name={method.field}
            inputMode={method.inputMode}
            autoComplete={method.autoComplete ?? "off"}
            autoCapitalize="off"
            spellCheck={false}
            required
            autoFocus
          />
        </Field>

        <Button type="submit" size="lg" disabled={pending}>
          {pending ? "Проверка…" : "Потвърди"}
        </Button>
      </form>

      <div className="flex flex-col items-start gap-1 border-t border-border-subtle pt-4">
        <p className="text-helper text-text-secondary">Друг начин за вход</p>
        {METHOD_KEYS.filter((key) => key !== methodKey).map((key) => (
          <Button
            key={key}
            variant="ghost"
            disabled={pending}
            onClick={() => switchTo(key)}
          >
            {METHODS[key].switchLabel}
          </Button>
        ))}
        <Button variant="ghost" disabled={pending} onClick={onBack}>
          Назад към входа
        </Button>
      </div>
    </div>
  );
}
