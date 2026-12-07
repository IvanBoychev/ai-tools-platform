"use client";

import { useEffect, useState, type FormEvent } from "react";
import { toast } from "sonner";

import { useAuth } from "@/app/auth-provider";
import { Button } from "@/components/ui/button";
import {
  api,
  ApiError,
  PasswordConfirmationCancelledError,
  TwoFactorRequiredError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";
import type { AdminSettings, TwoFactorPolicyValue } from "@/lib/types";

import { InlineError, InlineNotice, Loading } from "../../tools/status-views";
import { LoadFailure } from "../admin-states";
import { useAdminData } from "../use-admin-data";

/** Each option spells out what it does. The owner always needs 2FA: the setting can only widen the rule. */
const POLICY_OPTIONS: {
  value: TwoFactorPolicyValue;
  label: string;
  consequence: string;
}[] = [
  {
    value: "owner",
    label: "Само собственикът",
    consequence:
      "Само собственикът трябва да има двуфакторна защита. Останалите потребители могат да я включат по желание.",
  },
  {
    value: "all",
    label: "Всички потребители",
    consequence:
      "Всеки потребител трябва да има двуфакторна защита. Никой не се отписва, но който още няма, при следващата си заявка е пренасочен към настройката ѝ и не може да работи, докато не я включи.",
  },
];

/** The 2FA policy. Saving is a sensitive action: the API asks for the password again (423 → password dialog). */
export default function SettingsForm() {
  const { refresh } = useAuth();
  const { authenticated, data, loading, error, reload } =
    useAdminData<AdminSettings>("/api/admin/settings");
  const [selected, setSelected] = useState<TwoFactorPolicyValue | null>(null);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  // Cache Components keeps a visited page alive, hidden, with its state; effects are cleaned up when
  // it is hidden. A security setting must always show the saved value, so leaving the page drops any
  // unsaved selection and asks the API again (the bumped `reload` key makes the fetch effect run
  // again when the page is shown, and `loading` keeps the stale value off the screen until then).
  useEffect(() => {
    return () => {
      setSelected(null);
      setProblem(null);
      setNotice(null);
      reload();
    };
  }, [reload]);

  if (!authenticated || loading) {
    return <Loading />;
  }
  if (error !== null) {
    return <LoadFailure error={error} onRetry={reload} />;
  }
  if (data === null) {
    return <Loading />;
  }

  const saved = data.two_factor_policy.value;
  const value = selected ?? saved;

  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    setBusy(true);
    setProblem(null);
    setNotice(null);
    try {
      await api.put<AdminSettings>("/api/admin/settings", {
        two_factor_policy: value,
      });
      toast.success("Настройките са запазени.");
      setSelected(null);
      reload();
    } catch (caught) {
      if (caught instanceof PasswordConfirmationCancelledError) {
        // Nothing was saved: show the saved value again, not the draft, and say so.
        setSelected(null);
        setNotice("Промяната не е запазена.");
        return;
      }
      if (caught instanceof TwoFactorRequiredError) {
        return; // the global handler is moving the user
      }
      if (caught instanceof UnauthenticatedError) {
        void refresh();
        return;
      }
      setProblem(
        caught instanceof ValidationError
          ? caught.message
          : caught instanceof ApiError
            ? "Възникна грешка. Опитай отново."
            : "Няма връзка със сървъра.",
      );
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="flex flex-col gap-6">
      <h1 className="text-heading-03 text-text-primary">Настройки</h1>

      <form onSubmit={handleSubmit} className="flex max-w-[70ch] flex-col gap-6">
        <fieldset className="flex flex-col gap-2">
          <legend className="mb-2 text-heading-02 text-text-primary">
            Двуфакторна защита: кой е задължен
          </legend>
          {POLICY_OPTIONS.map((option) => (
            <label
              key={option.value}
              className="flex cursor-pointer items-start gap-3 bg-layer p-4 has-focus-visible:outline-2 has-focus-visible:-outline-offset-2 has-focus-visible:outline-focus"
            >
              <input
                type="radio"
                name="two_factor_policy"
                value={option.value}
                checked={value === option.value}
                onChange={() => setSelected(option.value)}
                className="mt-1 size-4 shrink-0 accent-interactive"
              />
              <span className="flex flex-col gap-1">
                <span className="text-body text-text-primary">{option.label}</span>
                <span className="text-body-compact text-text-secondary">
                  {option.consequence}
                </span>
              </span>
            </label>
          ))}
        </fieldset>

        {/* The status region exists before it has text, so screen readers announce the notice. */}
        <div role="status">{notice && <InlineNotice>{notice}</InlineNotice>}</div>
        {problem && <InlineError>{problem}</InlineError>}

        <div className="flex flex-wrap items-center gap-4">
          <Button type="submit" size="lg" disabled={busy || value === saved}>
            Запази
          </Button>
          <p className="text-helper text-text-secondary">
            За промяната ще те попитаме за паролата.
          </p>
        </div>
      </form>
    </div>
  );
}
