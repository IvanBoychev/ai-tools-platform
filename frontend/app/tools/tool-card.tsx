import Link from "next/link";

import type { ToolListItem } from "@/lib/types";

export const BADGE_CLASS =
  "rounded bg-zinc-200 px-1.5 py-0.5 text-xs dark:bg-zinc-800";

export default function ToolCard({ tool }: { tool: ToolListItem }) {
  return (
    <Link
      href={`/tools/${tool.id}`}
      className="flex flex-col overflow-hidden rounded-md border border-zinc-300 hover:border-zinc-500 dark:border-zinc-700 dark:hover:border-zinc-500"
    >
      <div className="aspect-video bg-zinc-100 dark:bg-zinc-900">
        {tool.image ? (
          // Plain <img>: the URL is an absolute API URL (spec), not optimized by next/image.
          // eslint-disable-next-line @next/next/no-img-element
          <img
            src={tool.image.url}
            alt={`Снимка на ${tool.name}`}
            loading="lazy"
            className="h-full w-full object-cover"
          />
        ) : (
          <div className="flex h-full items-center justify-center text-xs text-zinc-500">
            Няма снимка
          </div>
        )}
      </div>

      <div className="flex flex-1 flex-col gap-2 p-3">
        <h2 className="font-semibold">{tool.name}</h2>
        <p className="line-clamp-3 text-sm text-zinc-600 dark:text-zinc-400">
          {tool.description}
        </p>
        <div className="mt-auto flex flex-wrap gap-1 pt-1">
          {tool.categories.map((category) => (
            <span
              key={`c${category.id}`}
              className="rounded bg-blue-100 px-1.5 py-0.5 text-xs text-blue-900 dark:bg-blue-950 dark:text-blue-200"
            >
              {category.name}
            </span>
          ))}
          {tool.roles.map((role) => (
            <span key={role.value} className={BADGE_CLASS}>
              {role.label}
            </span>
          ))}
        </div>
      </div>
    </Link>
  );
}
