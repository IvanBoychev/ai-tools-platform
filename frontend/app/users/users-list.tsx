"use client";

import { useEffect, useState } from "react";

import { useRequireAuth } from "@/app/use-require-auth";
import { RoleTag } from "@/components/ui/tag";
import { api, ApiError, UnauthenticatedError } from "@/lib/api";
import type { User } from "@/lib/types";

import { ErrorBox, Forbidden, Loading } from "../tools/status-views";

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
  const { status, refresh } = useRequireAuth();
  const [reload, setReload] = useState(0);
  const [result, setResult] = useState<LoadResult | null>(null);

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
        backLabel="← Към таблото"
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

  return (
    <div className="flex flex-col gap-6">
      <h1 className="text-heading-03 text-text-primary">Потребители</h1>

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
          </li>
        ))}
      </ul>
    </div>
  );
}
