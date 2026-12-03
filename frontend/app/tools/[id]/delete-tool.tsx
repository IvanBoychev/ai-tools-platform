"use client";

import { useRouter } from "next/navigation";
import { useRef, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import { api, ApiError, UnauthenticatedError } from "@/lib/api";

import {
  PRIMARY_BUTTON_CLASS,
  SECONDARY_BUTTON_CLASS,
} from "../form/styles";

/** „Изтрий“ with an in-page confirmation (no window.confirm). */
export default function DeleteTool({ toolId }: { toolId: number }) {
  const router = useRouter();
  const { refresh } = useAuth();
  const [confirming, setConfirming] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Blocks a second click in the same tick, before `pending` re-renders.
  const deleting = useRef(false);

  async function handleDelete() {
    if (deleting.current) {
      return;
    }
    deleting.current = true;
    setPending(true);
    setError(null);
    try {
      await api.delete(`/api/tools/${toolId}`);
      router.replace("/tools");
      return; // stay "deleting" while navigating away
    } catch (caught) {
      if (caught instanceof UnauthenticatedError) {
        void refresh();
      } else if (caught instanceof ApiError && caught.status === 404) {
        router.replace("/tools"); // already gone
        return;
      } else if (caught instanceof ApiError && caught.status === 403) {
        setError("Нямаш права да изтриеш този инструмент.");
      } else if (caught instanceof ApiError) {
        setError("Възникна грешка. Опитай отново.");
      } else {
        setError("Няма връзка със сървъра.");
      }
      deleting.current = false;
      setPending(false);
    }
  }

  if (!confirming) {
    return (
      <button
        type="button"
        onClick={() => setConfirming(true)}
        className="rounded-md border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50 dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950"
      >
        Изтрий
      </button>
    );
  }

  return (
    <div
      role="alertdialog"
      aria-label="Потвърждение за изтриване"
      className="flex flex-col gap-3 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
    >
      <p>Сигурен ли си? Това ще изтрие инструмента и снимките му.</p>
      {error && <p role="alert">{error}</p>}
      <div className="flex gap-2">
        <button
          type="button"
          onClick={() => void handleDelete()}
          disabled={pending}
          className={PRIMARY_BUTTON_CLASS}
        >
          {pending ? "Изтриване…" : "Да, изтрий"}
        </button>
        <button
          type="button"
          onClick={() => {
            setConfirming(false);
            setError(null);
          }}
          disabled={pending}
          className={SECONDARY_BUTTON_CLASS}
        >
          Отказ
        </button>
      </div>
    </div>
  );
}
