"use client";

import { useEffect, useState } from "react";
import { toast } from "sonner";

import ConfirmAction from "@/app/ui/confirm-action";
import { useRequireAuth } from "@/app/use-require-auth";
import { RoleTag } from "@/components/ui/tag";
import {
  api,
  ApiError,
  PasswordConfirmationCancelledError,
  TwoFactorRequiredError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";
import type { User } from "@/lib/types";

import { ErrorBox, Forbidden, InlineError, Loading } from "../tools/status-views";

type LoadError = "forbidden" | "network" | "other";

/** The outcome of one request, tagged with the request it belongs to. */
type LoadResult = {
  key: number;
  users: User[] | null;
  error: LoadError | null;
};

function toLoadError(error: unknown): LoadError {
  if (error instanceof ApiError) {
    return error.status === 403 ? "forbidden" : "other";
  }
  return "network"; // fetch() itself failed
}

/**
 * Owner-only list of all users. There is deliberately NO client-side role
 * check: the page always asks the API, and the 403 answer decides what is shown.
 */
export default function UsersList() {
  const { status, user: me, refresh } = useRequireAuth();
  const [reload, setReload] = useState(0);
  const [result, setResult] = useState<LoadResult | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  // Cache Components: when the hidden page is shown again, effects run again,
  // so the list (and a changed permission) is always fresh.
  useEffect(() => {
    if (status !== "authenticated") {
      return;
    }
    let cancelled = false;
    api
      .get<User[]>("/api/users")
      .then((users) => {
        if (!cancelled) {
          setResult({ key: reload, users, error: null });
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        if (error instanceof UnauthenticatedError) {
          void refresh(); // status -> guest, the guard redirects to /login
        } else {
          setResult({ key: reload, users: null, error: toLoadError(error) });
        }
      });
    return () => {
      cancelled = true;
    };
  }, [status, reload, refresh]);

  // An error message belongs to the visit that caused it: drop it when the page is hidden.
  useEffect(() => {
    return () => setActionError(null);
  }, []);

  if (status !== "authenticated") {
    return <Loading />;
  }

  const current = result?.key === reload ? result : null;
  if (current === null) {
    return <Loading />;
  }
  if (current.error === "forbidden") {
    return (
      <Forbidden
        title="Нямаш достъп до тази страница."
        description="Списъкът с потребители е само за собственика."
        backHref="/dashboard"
        backLabel="Към таблото"
      />
    );
  }
  if (current.error !== null || current.users === null) {
    return (
      <ErrorBox
        network={current.error === "network"}
        onRetry={() => setReload((count) => count + 1)}
      />
    );
  }

  const users = current.users;

  /**
   * Clears another user's 2FA (lost phone and codes). 423 → the shared password dialog → retried
   * by the API client. The row is replaced with the answer, so the list is not reloaded.
   */
  async function resetTwoFactor(target: User) {
    setBusyId(target.id);
    setActionError(null);
    try {
      const updated = await api.post<User>(
        `/api/admin/users/${target.id}/two-factor/reset`,
      );
      setResult((previous) =>
        previous === null || previous.users === null
          ? previous
          : {
              ...previous,
              users: previous.users.map((item) =>
                item.id === updated.id ? updated : item,
              ),
            },
      );
      toast.success("Двуфакторната защита е нулирана.");
    } catch (caught) {
      if (
        caught instanceof PasswordConfirmationCancelledError ||
        caught instanceof TwoFactorRequiredError
      ) {
        return; // nothing happened / the global handler is moving the user
      }
      if (caught instanceof UnauthenticatedError) {
        void refresh();
        return;
      }
      setActionError(
        caught instanceof ValidationError
          ? (caught.errors.user?.[0] ?? caught.message)
          : caught instanceof ApiError
            ? "Възникна грешка. Опитай отново."
            : "Няма връзка със сървъра.",
      );
    } finally {
      setBusyId(null);
    }
  }

  /** „Нулирай 2FA“ only for another user who has one; never for oneself (the API refuses it too). */
  function resetButton(target: User) {
    if (!target.two_factor_enabled || target.id === me?.id) {
      return null;
    }
    return (
      <ConfirmAction
        label="Нулирай 2FA"
        ariaLabel={`Нулирай 2FA на ${target.name}`}
        variant="dangerGhost"
        title="Нулиране на двуфакторната защита"
        description={`Двуфакторната защита на ${target.name} ще бъде изключена, а всички сесии на ${target.name} ще бъдат прекратени. Ако е задължителна, ще трябва да се настрои отново при следващия вход.`}
        confirmLabel="Нулирай"
        confirmVariant="danger"
        disabled={busyId !== null}
        onConfirm={() => void resetTwoFactor(target)}
      />
    );
  }

  return (
    <div className="flex flex-col gap-6">
      <h1 className="text-heading-03 text-text-primary">Потребители</h1>

      {actionError && <InlineError>{actionError}</InlineError>}

      {/* md and up: table */}
      <table className="hidden w-full border-collapse bg-layer text-left text-body-compact text-text-primary md:table">
        <caption className="sr-only">Потребители на платформата</caption>
        <thead>
          <tr className="bg-layer-2">
            <th scope="col" className="px-4 py-3 font-semibold">
              Име
            </th>
            <th scope="col" className="px-4 py-3 font-semibold">
              Имейл
            </th>
            <th scope="col" className="px-4 py-3 font-semibold">
              Роля
            </th>
            <th scope="col" className="px-4 py-3 font-semibold">
              2FA
            </th>
            <th scope="col" className="px-4 py-3 font-semibold">
              <span className="sr-only">Действия</span>
            </th>
          </tr>
        </thead>
        <tbody>
          {users.map((user) => (
            <tr key={user.id} className="border-b border-border-subtle">
              <td className="px-4 py-3">{user.name}</td>
              <td className="px-4 py-3">{user.email}</td>
              <td className="px-4 py-3">
                <RoleTag role={user.role.value}>{user.role.label}</RoleTag>
              </td>
              <td className="px-4 py-3">
                {user.two_factor_enabled ? "Включена" : "Изключена"}
              </td>
              <td className="px-4 py-3">{resetButton(user)}</td>
            </tr>
          ))}
        </tbody>
      </table>

      {/* below md: stacked list */}
      <ul className="bg-layer md:hidden">
        {users.map((user) => (
          <li
            key={user.id}
            className="flex flex-col items-start gap-1 border-b border-border-subtle p-4"
          >
            <span className="text-heading-01 text-text-primary">
              {user.name}
            </span>
            <span className="text-body-compact break-all text-text-secondary">
              {user.email}
            </span>
            <RoleTag role={user.role.value}>{user.role.label}</RoleTag>
            <span className="text-body-compact text-text-secondary">
              2FA: {user.two_factor_enabled ? "включена" : "изключена"}
            </span>
            {resetButton(user)}
          </li>
        ))}
      </ul>
    </div>
  );
}
