"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { toast } from "sonner";

import ConfirmAction from "@/app/ui/confirm-action";
import { useRequireAuth } from "@/app/use-require-auth";
import { Button } from "@/components/ui/button";
import { Tag } from "@/components/ui/tag";
import { Tile } from "@/components/ui/tile";
import {
  api,
  ApiError,
  PasswordConfirmationCancelledError,
  TooManyRequestsError,
  TwoFactorRequiredError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";
import { needsTwoFactorSetup, tooManyRequestsMessage } from "@/lib/two-factor";
import type { TwoFactorQrCode, TwoFactorSecretKey } from "@/lib/types";

import { InlineError, InlineNotice, Loading } from "../../tools/status-views";
import EnableTwoFactor from "./enable-two-factor";
import RecoveryCodes from "./recovery-codes";

/**
 * What the 2FA card shows. `continueAfter`: the setup began because the user MUST have 2FA
 * (or came from `?setup=1`), so after „Готово“ they go on to the dashboard instead of staying
 * on a page with nothing left to do.
 */
type View =
  | { kind: "status" }
  | { kind: "enable"; svg: string; secretKey: string; continueAfter: boolean }
  | {
      kind: "codes";
      codes: string[];
      title: string;
      doneMessage: string;
      continueAfter: boolean;
    };

const STATUS: View = { kind: "status" };

function errorMessage(error: unknown): string {
  if (error instanceof ValidationError) {
    // The backend's own (Bulgarian) reason, e.g. „… е задължителна … и не може да бъде изключена“.
    return error.errors.two_factor?.[0] ?? "Възникна грешка. Опитай отново.";
  }
  if (error instanceof TooManyRequestsError) {
    return tooManyRequestsMessage(error);
  }
  if (error instanceof ApiError) {
    return "Възникна грешка. Опитай отново.";
  }
  return "Няма връзка със сървъра.";
}

export default function SecurityView() {
  const router = useRouter();
  const searchParams = useSearchParams();
  // The setup page itself must stay reachable for a user who is locked out of everything else.
  const { status, user, refresh } = useRequireAuth({ allowTwoFactorSetup: true });

  const [view, setView] = useState<View>(STATUS);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Cache Components keeps a visited page alive (hidden). Effects are cleaned up when it is
  // hidden, so this drops any recovery codes and a half-done setup the moment the user leaves.
  useEffect(() => {
    return () => {
      setView(STATUS);
      setError(null);
    };
  }, []);

  if (status !== "authenticated" || user === null) {
    return <Loading />;
  }

  const mustSetUp = needsTwoFactorSetup(user);
  const enabled = user.two_factor_enabled;
  // Captured when an action starts: the user changes under us once the 2FA is confirmed.
  const continueAfter = mustSetUp || searchParams.get("setup") === "1";

  /** Runs an API action with one busy flag and one place for its error. */
  async function run(action: () => Promise<void>) {
    setBusy(true);
    setError(null);
    try {
      await action();
    } catch (caught) {
      if (caught instanceof PasswordConfirmationCancelledError) {
        return; // The user changed their mind in the password dialog: nothing happened.
      }
      if (caught instanceof TwoFactorRequiredError) {
        return; // The global handler is already moving the user.
      }
      if (caught instanceof UnauthenticatedError) {
        void refresh();
        return;
      }
      setError(errorMessage(caught));
    } finally {
      setBusy(false);
    }
  }

  /** `POST` enable (423 → password dialog → retried by the API client), then QR + key. */
  function startEnable() {
    return run(async () => {
      await api.post("/user/two-factor-authentication");
      const [qr, secret] = await Promise.all([
        api.get<TwoFactorQrCode>("/user/two-factor-qr-code"),
        api.get<TwoFactorSecretKey>("/user/two-factor-secret-key"),
      ]);
      setView({
        kind: "enable",
        svg: qr.svg,
        secretKey: secret.secretKey,
        continueAfter,
      });
    });
  }

  function regenerateCodes() {
    return run(async () => {
      await api.post("/user/two-factor-recovery-codes");
      const codes = await api.get<string[]>("/user/two-factor-recovery-codes");
      setView({
        kind: "codes",
        codes,
        title: "Нови кодове за възстановяване",
        doneMessage: "Новите кодове за възстановяване са запазени.",
        continueAfter: false,
      });
    });
  }

  function disable() {
    return run(async () => {
      await api.delete("/user/two-factor-authentication");
      await refresh();
      toast.success("Двуфакторната защита е изключена.");
    });
  }

  async function handleConfirmed(
    codes: string[] | null,
    after: boolean,
  ) {
    // The 2FA counts from the confirmation on: learn it before showing anything else.
    await refresh();
    if (codes === null) {
      setView(STATUS);
      setError(
        "Двуфакторната защита е включена, но кодовете за възстановяване не се заредиха. Създай нови с „Нови кодове за възстановяване“.",
      );
      return;
    }
    setView({
      kind: "codes",
      codes,
      title: "Кодове за възстановяване",
      doneMessage: "Двуфакторната защита е включена.",
      continueAfter: after,
    });
  }

  function handleDone(done: Extract<View, { kind: "codes" }>) {
    // The codes leave the page's state here.
    setView(STATUS);
    toast.success(done.doneMessage);
    if (done.continueAfter) {
      router.replace("/dashboard");
    }
  }

  return (
    <div className="flex flex-col gap-8">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <h1 className="text-heading-03 text-text-primary">Сигурност</h1>
        <Button variant="ghost" asChild>
          <Link href="/profile">Към профила</Link>
        </Button>
      </div>

      {mustSetUp && (
        <InlineNotice>
          Двуфакторната защита е задължителна за твоя профил. Включи я, за да
          продължиш да работиш с платформата.
        </InlineNotice>
      )}

      {error && <InlineError>{error}</InlineError>}

      <Tile className="flex flex-col gap-6 p-6">
        {view.kind === "enable" ? (
          <EnableTwoFactor
            svg={view.svg}
            secretKey={view.secretKey}
            onConfirmed={(codes) => void handleConfirmed(codes, view.continueAfter)}
            onCancel={() => setView(STATUS)}
          />
        ) : view.kind === "codes" ? (
          <RecoveryCodes
            codes={view.codes}
            title={view.title}
            onDone={() => handleDone(view)}
          />
        ) : (
          <section aria-labelledby="two-factor" className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center gap-4">
              <h2 id="two-factor" className="text-heading-02 text-text-primary">
                Двуфакторна защита
              </h2>
              <Tag>{enabled ? "Включена" : "Изключена"}</Tag>
            </div>

            <p className="text-body text-text-secondary">
              {enabled
                ? "При вход, освен паролата, въвеждаш и код от приложението за удостоверяване."
                : "Добави втора стъпка при вход: код от приложение за удостоверяване, например Google Authenticator."}
            </p>

            {enabled && user.two_factor_required && (
              <p className="text-body-compact text-text-secondary">
                Двуфакторната защита е задължителна за твоя профил, затова не
                може да бъде изключена.
              </p>
            )}

            <div className="flex flex-wrap items-center gap-2">
              {enabled ? (
                <>
                  <ConfirmAction
                    label="Нови кодове за възстановяване"
                    variant="secondary"
                    title="Да създадем ли нови кодове?"
                    description="Старите кодове за възстановяване спират да работят. Новите ще се покажат само веднъж."
                    confirmLabel="Създай нови"
                    disabled={busy}
                    onConfirm={() => void regenerateCodes()}
                  />
                  {!user.two_factor_required && (
                    <ConfirmAction
                      label="Изключи"
                      variant="dangerGhost"
                      title="Да изключим ли двуфакторната защита?"
                      description="При вход ще се иска само паролата. Кодовете за възстановяване ще бъдат изтрити."
                      confirmLabel="Изключи"
                      confirmVariant="danger"
                      disabled={busy}
                      onConfirm={() => void disable()}
                    />
                  )}
                </>
              ) : (
                <Button disabled={busy} onClick={() => void startEnable()}>
                  {busy ? "Моля, изчакай…" : "Включи"}
                </Button>
              )}
            </div>
          </section>
        )}
      </Tile>
    </div>
  );
}
