"use client";

import { useState } from "react";

import { InlineError } from "@/app/tools/status-views";
import { Button } from "@/components/ui/button";
import { Field, Input } from "@/components/ui/field";
import {
  api,
  PasswordConfirmationCancelledError,
  TooManyRequestsError,
  ValidationError,
} from "@/lib/api";
import { tooManyRequestsMessage } from "@/lib/two-factor";

/** The QR code is shown as an image (data URI), never as inline SVG markup. */
function toBase64(text: string): string {
  let binary = "";
  for (const byte of new TextEncoder().encode(text)) {
    binary += String.fromCharCode(byte);
  }
  return btoa(binary);
}

type Props = {
  /** Complete `<svg>` document from `GET /user/two-factor-qr-code`. */
  svg: string;
  /** Base32 secret for manual entry. */
  secretKey: string;
  /** Confirmed. `codes` is null when the 2FA is on but loading the recovery codes failed. */
  onConfirmed: (codes: string[] | null) => void;
  onCancel: () => void;
};

/**
 * Steps 2 and 3 of the setup: scan (or type the key), prove it with a code. The secret already
 * exists but does NOT count until `POST /user/confirmed-two-factor-authentication` succeeds.
 */
export default function EnableTwoFactor({
  svg,
  secretKey,
  onConfirmed,
  onCancel,
}: Props) {
  const [error, setError] = useState<string | null>(null);
  const [fieldError, setFieldError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const code = String(new FormData(event.currentTarget).get("code") ?? "").replace(
      /\s/g,
      "",
    );

    setPending(true);
    setError(null);
    setFieldError(null);
    try {
      await api.post("/user/confirmed-two-factor-authentication", { code });
    } catch (caught) {
      if (caught instanceof ValidationError) {
        setFieldError("Невалиден код. Провери часа на телефона си и опитай отново.");
      } else if (caught instanceof TooManyRequestsError) {
        setError(tooManyRequestsMessage(caught));
      } else if (!(caught instanceof PasswordConfirmationCancelledError)) {
        setError("Възникна грешка. Опитай отново.");
      }
      setPending(false);
      return;
    }

    // From here on the 2FA counts. Failing to read the codes must not look like a failed setup.
    let codes: string[] | null = null;
    try {
      codes = await api.get<string[]>("/user/two-factor-recovery-codes");
    } catch {
      codes = null;
    }
    setPending(false);
    onConfirmed(codes);
  }

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-2">
        <h2 className="text-heading-02 text-text-primary">
          Включване на двуфакторната защита
        </h2>
        <ol className="list-decimal pl-6 text-body-compact text-text-secondary">
          <li>
            Сканирай QR кода с приложение за удостоверяване (например Google
            Authenticator) или въведи ключа ръчно.
          </li>
          <li>Въведи 6-цифрения код от приложението, за да потвърдиш.</li>
        </ol>
      </div>

      <div className="flex flex-col gap-6 sm:flex-row sm:items-start">
        {/*
          Fortify's SVG has NO quiet zone: its dark modules reach the edge, so on a dark page they
          merge with the background and a scanner cannot find the code. The white frame supplies
          the quiet zone (the image is ~4.7 px per module; 24 px = 5 modules, the spec asks for 4)
          in both themes. The image is a fixed 192 px that CSS cannot shrink.
        */}
        <div
          data-testid="qr-frame"
          className="w-fit shrink-0 bg-qr-background p-6"
        >
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={`data:image/svg+xml;base64,${toBase64(svg)}`}
            alt="QR код за приложението за удостоверяване"
            width={192}
            height={192}
            className="block size-48 max-w-none min-w-48 shrink-0"
          />
        </div>
        <div className="flex min-w-0 flex-1 flex-col gap-2">
          <Field
            label="Ключ за ръчно въвеждане"
            helper="Ако не можеш да сканираш кода, въведи този ключ в приложението."
          >
            <Input
              readOnly
              value={secretKey}
              onFocus={(event) => event.currentTarget.select()}
              autoComplete="off"
              spellCheck={false}
              className="font-mono"
            />
          </Field>
        </div>
      </div>

      <form onSubmit={handleSubmit} className="flex flex-col gap-6">
        {error && <InlineError>{error}</InlineError>}

        <Field label="Код от приложението" error={fieldError ?? undefined}>
          <Input
            type="text"
            name="code"
            inputMode="numeric"
            autoComplete="one-time-code"
            spellCheck={false}
            required
            autoFocus
          />
        </Field>

        <div className="flex flex-wrap gap-2">
          <Button type="submit" size="lg" disabled={pending}>
            {pending ? "Проверка…" : "Потвърди и включи"}
          </Button>
          <Button
            variant="secondary"
            size="lg"
            disabled={pending}
            onClick={onCancel}
          >
            Отказ
          </Button>
        </div>
      </form>
    </div>
  );
}
