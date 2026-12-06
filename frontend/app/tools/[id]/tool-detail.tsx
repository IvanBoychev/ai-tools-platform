"use client";

import { ArrowLeftIcon, ExternalLinkIcon } from "lucide-react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useState } from "react";

import { ReviewMessages, useToolReview } from "@/app/admin/review-actions";
import Markdown from "@/app/ui/markdown";
import { useRequireAuth } from "@/app/use-require-auth";
import { Button } from "@/components/ui/button";
import { RoleTag, Tag } from "@/components/ui/tag";
import { api, ApiError, UnauthenticatedError } from "@/lib/api";
import type { Tool } from "@/lib/types";

import { ErrorBox, Loading, NotFound } from "../status-views";
import DeleteTool from "./delete-tool";
import FeedbackSection, { isFeedbackOpen } from "./feedback/feedback-section";
import ReviewBanner from "./review-banner";

type DetailError = "not-found" | "network" | "other";

/** The outcome of one request, tagged with the id it belongs to. */
type DetailResult = {
  id: string;
  tool: Tool | null;
  error: DetailError | null;
  /**
   * True from the moment the page is hidden (or about to reload) until the next answer lands: what is
   * on screen is the last known state, which may be out of date (the tool may have gone back to
   * review since). Things that must not ask the API about a possibly-changed tool wait for `false`.
   */
  stale: boolean;
};

function toDetailError(error: unknown): DetailError {
  if (error instanceof ApiError) {
    return error.status === 404 ? "not-found" : "other";
  }
  return "network";
}

function formatDate(value: string): string {
  return new Date(value).toLocaleDateString("bg-BG");
}

/** Keyboard focus for links that wrap a tag or sit inside text. */
const LINK_CLASS = "focus-ring hover:underline";

export default function ToolDetail() {
  const { id } = useParams<{ id: string }>();
  const { status, user, refresh } = useRequireAuth();
  const [reload, setReload] = useState(0);
  const [result, setResult] = useState<DetailResult | null>(null);
  // The owner's „Одобри“ / „Откажи“. After a review, or a 409 („edited meanwhile“), the tool is
  // loaded again so the next try sends the version that is really there.
  const review = useToolReview(() => setReload((count) => count + 1));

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
          setResult({ id: key, tool, error: null, stale: false });
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        if (error instanceof UnauthenticatedError) {
          void refresh(); // status -> guest, the guard redirects to /login
        } else {
          setResult({
            id: key,
            tool: null,
            error: toDetailError(error),
            stale: false,
          });
        }
      });
    return () => {
      cancelled = true;
      // Hidden (Cache Components keeps the page) or reloading: the tool on screen is now "last known".
      setResult((previous) =>
        previous === null ? previous : { ...previous, stale: true },
      );
    };
  }, [status, id, validId, key, refresh]);

  if (status !== "authenticated") {
    return <Loading />;
  }
  if (!validId) {
    return <NotFound />;
  }

  const fresh = result?.id === key ? result : null;
  // While it reloads (after a review) keep showing the same tool instead of a blank „Зареждане…“.
  const previous =
    fresh === null && result?.tool?.id === Number(id) ? result : null;
  const current = fresh ?? previous;
  if (current === null) {
    return <Loading />;
  }
  if (current.error === "not-found") {
    return <NotFound />;
  }
  if (current.error !== null || current.tool === null) {
    return (
      <ErrorBox
        network={current.error === "network"}
        onRetry={() => setReload((count) => count + 1)}
      />
    );
  }

  const tool = current.tool;
  // The review buttons follow the API's own rule (`ToolPolicy::review`), not the role name.
  const canReview = tool.can.review;

  return (
    <article className="flex flex-col gap-8">
      <Link
        href="/tools"
        className="focus-ring inline-flex items-center gap-2 self-start text-body-compact text-link hover:underline"
      >
        <ArrowLeftIcon aria-hidden className="size-4" />
        Всички инструменти
      </Link>

      {/* Reading column: max 70ch. */}
      <div className="flex max-w-[70ch] flex-col gap-8">
        {canReview && <ReviewMessages review={review} />}
        {user && (
          <ReviewBanner
            tool={tool}
            viewerId={user.id}
            canReview={canReview}
            review={review}
          />
        )}

        <header className="flex flex-col gap-4">
          <h1 className="text-heading-03 text-text-primary">{tool.name}</h1>
          <p className="text-body text-text-secondary">{tool.description}</p>

          <div className="flex flex-wrap items-start gap-2">
            {/* Both URLs are validated as http(s) by the backend. */}
            <Button asChild>
              <a href={tool.url} target="_blank" rel="noopener noreferrer">
                Към сайта
                <ExternalLinkIcon aria-hidden />
                <span className="sr-only">(отваря се в нов раздел)</span>
              </a>
            </Button>
            {tool.documentation_url && (
              <Button variant="secondary" asChild>
                <a
                  href={tool.documentation_url}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  Документация
                  <ExternalLinkIcon aria-hidden />
                  <span className="sr-only">(отваря се в нов раздел)</span>
                </a>
              </Button>
            )}
          </div>

          {/* The backend policy decides (`can`); the UI only shows or hides. */}
          {(tool.can.update || tool.can.delete) && (
            <div className="flex flex-wrap items-start gap-2">
              {tool.can.update && (
                <Button variant="secondary" asChild>
                  <Link href={`/tools/${tool.id}/edit`}>Редактирай</Link>
                </Button>
              )}
              {tool.can.delete && (
                <DeleteTool toolId={tool.id} toolName={tool.name} />
              )}
            </div>
          )}
        </header>

        <dl className="flex flex-col gap-4">
          <div className="flex flex-col gap-1">
            <dt className="text-helper text-text-secondary">Категории</dt>
            <dd className="flex flex-wrap gap-x-4 gap-y-1 text-body-compact">
              {tool.categories.map((category) => (
                <Link
                  key={category.id}
                  href={`/tools?category=${encodeURIComponent(category.slug)}`}
                  className={`${LINK_CLASS} text-link`}
                >
                  {category.name}
                </Link>
              ))}
            </dd>
          </div>

          <div className="flex flex-col gap-1">
            <dt className="text-helper text-text-secondary">
              Препоръчан за роли
            </dt>
            <dd className="flex flex-wrap gap-1">
              {tool.roles.map((role) => (
                <Link
                  key={role.value}
                  href={`/tools?role=${encodeURIComponent(role.value)}`}
                  className={`${LINK_CLASS} rounded-full`}
                >
                  <RoleTag role={role.value}>{role.label}</RoleTag>
                </Link>
              ))}
            </dd>
          </div>

          {tool.tags.length > 0 && (
            <div className="flex flex-col gap-1">
              <dt className="text-helper text-text-secondary">Тагове</dt>
              <dd className="flex flex-wrap gap-1">
                {tool.tags.map((tag) => (
                  <Link
                    key={tag.id}
                    href={`/tools?tag=${encodeURIComponent(tag.slug)}`}
                    className={`${LINK_CLASS} rounded-full`}
                  >
                    {/* On the page background `layer-2` would be invisible in light mode. */}
                    <Tag className="border border-border-subtle bg-layer">
                      #{tag.name}
                    </Tag>
                  </Link>
                ))}
              </dd>
            </div>
          )}
        </dl>

        <p className="text-helper text-text-secondary">
          {tool.creator
            ? `Добавен от ${tool.creator.name}`
            : "Добавен от изтрит потребител"}
          {" · "}
          {formatDate(tool.created_at)}
        </p>

        <section className="flex flex-col gap-2">
          <h2 className="text-heading-02 text-text-primary">Как се използва</h2>
          <Markdown>{tool.usage}</Markdown>
        </section>

        {tool.examples && (
          <section className="flex flex-col gap-2">
            <h2 className="text-heading-02 text-text-primary">
              Реални примери
            </h2>
            <Markdown>{tool.examples}</Markdown>
          </section>
        )}
      </div>

      {tool.images.length > 0 && (
        <section className="flex flex-col gap-4">
          <h2 className="text-heading-02 text-text-primary">Снимки</h2>
          <ul className="grid grid-cols-2 gap-4 lg:grid-cols-3">
            {tool.images.map((image) => (
              <li key={image.id}>
                <a
                  href={image.url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="focus-ring block aspect-square overflow-hidden border border-border-subtle bg-layer"
                >
                  {/* Plain <img>: absolute API URL (spec), not optimized by next/image. */}
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img
                    src={image.url}
                    alt={image.original_name}
                    loading="lazy"
                    className="size-full object-contain"
                  />
                  <span className="sr-only">(отваря се в нов раздел)</span>
                </a>
              </li>
            ))}
          </ul>
        </section>
      )}

      {/* Not while the tool is stale: an author's edit sends an approved tool back to review, and the
          comments of a tool that is not approved any more answer 422 (a console error). The section
          appears when this visit's answer is in, and then starts from a fresh list. */}
      {user && !current.stale && isFeedbackOpen(tool) && (
        <FeedbackSection key={tool.id} tool={tool} viewerId={user.id} />
      )}
    </article>
  );
}
