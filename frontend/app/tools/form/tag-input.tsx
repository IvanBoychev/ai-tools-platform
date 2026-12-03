"use client";

import { useState } from "react";

import { MAX_TAG_LENGTH, MAX_TAGS } from "./validation";
import { INPUT_CLASS } from "./styles";

export type TagAddResult = {
  tags: string[];
  /** Why something was not added, or null. */
  problem: string | null;
};

/**
 * Adds the tags typed in `raw` (comma separated) to `tags`: trimmed, empty ones
 * dropped, case-insensitive duplicates skipped, max 10 tags of max 40 characters.
 * The backend collapses duplicates by slug as well; this is only UX.
 */
export function addTags(tags: string[], raw: string): TagAddResult {
  const next = [...tags];
  let problem: string | null = null;

  for (const part of raw.split(",")) {
    const tag = part.trim();
    if (tag === "") {
      continue;
    }
    if (tag.length > MAX_TAG_LENGTH) {
      problem = `Тагът „${tag.slice(0, 15)}…“ е по-дълъг от ${MAX_TAG_LENGTH} символа.`;
      continue;
    }
    if (next.some((existing) => existing.toLowerCase() === tag.toLowerCase())) {
      continue;
    }
    if (next.length >= MAX_TAGS) {
      problem = `Най-много ${MAX_TAGS} тага.`;
      break;
    }
    next.push(tag);
  }

  return { tags: next, problem };
}

type Props = {
  tags: string[];
  /** The text in the input. Owned by the form so submit can add what is left in it. */
  draft: string;
  onDraftChange: (draft: string) => void;
  onTagsChange: (tags: string[]) => void;
  error?: string;
};

export default function TagInput({
  tags,
  draft,
  onDraftChange,
  onTagsChange,
  error,
}: Props) {
  const [problem, setProblem] = useState<string | null>(null);

  function commit(raw: string) {
    const result = addTags(tags, raw);
    onTagsChange(result.tags);
    setProblem(result.problem);
    onDraftChange(result.problem === null ? "" : raw);
  }

  function handleKeyDown(event: React.KeyboardEvent<HTMLInputElement>) {
    if (event.key === "Enter" || event.key === ",") {
      // Enter must not submit the whole form.
      event.preventDefault();
      commit(draft);
    } else if (event.key === "Backspace" && draft === "" && tags.length > 0) {
      onTagsChange(tags.slice(0, -1));
      setProblem(null);
    }
  }

  const message = problem ?? error;

  return (
    <div className="flex flex-col gap-2">
      {tags.length > 0 && (
        <ul className="flex flex-wrap gap-1" aria-label="Избрани тагове">
          {tags.map((tag) => (
            <li
              key={tag.toLowerCase()}
              className="flex items-center gap-1 rounded border border-zinc-300 px-1.5 py-0.5 text-xs dark:border-zinc-700"
            >
              #{tag}
              <button
                type="button"
                onClick={() => {
                  onTagsChange(tags.filter((existing) => existing !== tag));
                  setProblem(null);
                }}
                aria-label={`Премахни тага ${tag}`}
                className="px-0.5 hover:text-red-600"
              >
                ×
              </button>
            </li>
          ))}
        </ul>
      )}
      <input
        type="text"
        value={draft}
        onChange={(event) => onDraftChange(event.target.value)}
        onKeyDown={handleKeyDown}
        onBlur={() => draft.trim() !== "" && commit(draft)}
        placeholder="Напиши таг и натисни Enter или запетая"
        aria-label="Нов таг"
        aria-invalid={message ? true : undefined}
        className={INPUT_CLASS}
      />
      {message && (
        <p role="alert" className="text-sm text-red-700 dark:text-red-400">
          {message}
        </p>
      )}
    </div>
  );
}
