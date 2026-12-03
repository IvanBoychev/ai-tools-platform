"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useState } from "react";

import Markdown from "@/app/ui/markdown";
import { useRequireAuth } from "@/app/use-require-auth";
import { api, ApiError, UnauthenticatedError } from "@/lib/api";
import type { Tool } from "@/lib/types";

import { BADGE_CLASS } from "../tool-card";

type DetailError = "not-found" | "network" | "other";

/** The outcome of one request, tagged with the id it belongs to. */
type DetailResult = {
  id: string;
  tool: Tool | null;
  error: DetailError | null;
};

const LINK_BUTTON_CLASS =
  "rounded-md border border-zinc-300 px-3 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-900";

function toDetailError(error: unknown): DetailError {
  if (error instanceof ApiError) {
    return error.status === 404 ? "not-found" : "other";
  }
  return "network";
}

function formatDate(value: string): string {
  return new Date(value).toLocaleDateString("bg-BG");
}

function NotFound() {
  return (
    <div className="flex flex-col items-start gap-3">
      <h1 className="text-2xl font-semibold tracking-tight">
        Инструментът не е намерен.
      </h1>
      <Link href="/tools" className={LINK_BUTTON_CLASS}>
        ← Всички инструменти
      </Link>
    </div>
  );
}

export default function ToolDetail() {
  const { id } = useParams<{ id: string }>();
  const { status, refresh } = useRequireAuth();
  const [reload, setReload] = useState(0);
  const [result, setResult] = useState<DetailResult | null>(null);

  // A non-numeric id can never exist: no request needed.
  const validId = /^\d+$/.test(id);
  const key = `${id}#${reload}`;

  useEffect(() => {
    if (status !== "authenticated" || !validId) {
      return;
    }
    let cancelled = false;
    api
      .get<Tool>(`/api/tools/${id}`)
      .then((tool) => {
        if (!cancelled) {
          setResult({ id: key, tool, error: null });
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        if (error instanceof UnauthenticatedError) {
          void refresh(); // status -> guest, the guard redirects to /login
        } else {
          setResult({ id: key, tool: null, error: toDetailError(error) });
        }
      });
    return () => {
      cancelled = true;
    };
  }, [status, id, validId, key, refresh]);

  if (status !== "authenticated") {
    return <p className="text-zinc-600 dark:text-zinc-400">Зареждане…</p>;
  }
  if (!validId) {
    return <NotFound />;
  }

  const current = result?.id === key ? result : null;
  if (current === null) {
    return <p className="text-zinc-600 dark:text-zinc-400">Зареждане…</p>;
  }
  if (current.error === "not-found") {
    return <NotFound />;
  }
  if (current.error !== null || current.tool === null) {
    return (
      <div
        role="alert"
        className="flex flex-col items-start gap-3 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
      >
        {current.error === "network"
          ? "Няма връзка със сървъра."
          : "Възникна грешка. Опитай отново."}
        <button
          type="button"
          onClick={() => setReload((count) => count + 1)}
          className={LINK_BUTTON_CLASS}
        >
          Опитай отново
        </button>
      </div>
    );
  }

  const tool = current.tool;

  return (
    <article className="flex flex-col gap-6">
      <Link href="/tools" className="text-sm hover:underline">
        ← Всички инструменти
      </Link>

      <header className="flex flex-col gap-3">
        <h1 className="text-3xl font-semibold tracking-tight">{tool.name}</h1>
        <p className="text-zinc-700 dark:text-zinc-300">{tool.description}</p>

        <div className="flex flex-wrap gap-2">
          {/* Both URLs are validated as http(s) by the backend. */}
          <a
            href={tool.url}
            target="_blank"
            rel="noopener noreferrer"
            className="rounded-md bg-zinc-900 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-300"
          >
            Към сайта
          </a>
          {tool.documentation_url && (
            <a
              href={tool.documentation_url}
              target="_blank"
              rel="noopener noreferrer"
              className={LINK_BUTTON_CLASS}
            >
              Документация
            </a>
          )}
        </div>

        <div className="flex flex-wrap gap-1">
          {tool.categories.map((category) => (
            <Link
              key={`c${category.id}`}
              href={`/tools?category=${encodeURIComponent(category.slug)}`}
              className="rounded bg-blue-100 px-1.5 py-0.5 text-xs text-blue-900 hover:underline dark:bg-blue-950 dark:text-blue-200"
            >
              {category.name}
            </Link>
          ))}
          {tool.roles.map((role) => (
            <Link
              key={role.value}
              href={`/tools?role=${encodeURIComponent(role.value)}`}
              className={`${BADGE_CLASS} hover:underline`}
            >
              {role.label}
            </Link>
          ))}
          {tool.tags.map((tag) => (
            <Link
              key={`t${tag.id}`}
              href={`/tools?tag=${encodeURIComponent(tag.slug)}`}
              className="rounded border border-zinc-300 px-1.5 py-0.5 text-xs hover:underline dark:border-zinc-700"
            >
              #{tag.name}
            </Link>
          ))}
        </div>

        <p className="text-sm text-zinc-500">
          {tool.creator
            ? `Добавен от ${tool.creator.name}`
            : "Добавен от изтрит потребител"}
          {" · "}
          {formatDate(tool.created_at)}
        </p>
      </header>

      <section className="flex flex-col gap-2">
        <h2 className="text-xl font-semibold">Как се използва</h2>
        <Markdown>{tool.usage}</Markdown>
      </section>

      {tool.examples && (
        <section className="flex flex-col gap-2">
          <h2 className="text-xl font-semibold">Реални примери</h2>
          <Markdown>{tool.examples}</Markdown>
        </section>
      )}

      {tool.images.length > 0 && (
        <section className="flex flex-col gap-2">
          <h2 className="text-xl font-semibold">Снимки</h2>
          <div className="grid gap-3 sm:grid-cols-2">
            {tool.images.map((image) => (
              <a
                key={image.id}
                href={image.url}
                target="_blank"
                rel="noopener noreferrer"
                className="overflow-hidden rounded-md border border-zinc-300 dark:border-zinc-700"
              >
                {/* Plain <img>: absolute API URL (spec), not optimized by next/image. */}
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img
                  src={image.url}
                  alt={image.original_name}
                  loading="lazy"
                  className="w-full object-contain"
                />
              </a>
            ))}
          </div>
        </section>
      )}
    </article>
  );
}
