"use client";

import { useEffect, useState } from "react";

import type { Category, RoleOption, Tag } from "@/lib/types";

import { hasFilters, type Filters } from "./query";

export type FilterOptions = {
  roles: RoleOption[];
  categories: Category[];
  tags: Tag[];
};

const SELECT_CLASS =
  "rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900";

const SEARCH_DEBOUNCE_MS = 300;

type Props = {
  /** Applied filters, read from the URL. */
  filters: Filters;
  options: FilterOptions;
  optionsFailed: boolean;
  /** Selects and "clear": a new history entry, page back to 1. */
  onChange: (changes: Partial<Filters>) => void;
  /** Debounced search: replaces the history entry, page back to 1. */
  onSearch: (search: string) => void;
  onClear: () => void;
};

export default function FilterBar({
  filters,
  options,
  optionsFailed,
  onChange,
  onSearch,
  onClear,
}: Props) {
  // What is typed in the box. The URL stays the source of truth for the
  // applied search: when it changes for another reason (back/forward, clear),
  // the box follows. This is adjusted while rendering, not in an effect. It is
  // skipped when the URL only caught up with what was typed (trailing spaces
  // are trimmed in the URL, so the text would otherwise jump).
  const [text, setText] = useState(filters.search);
  const [seenUrlSearch, setSeenUrlSearch] = useState(filters.search);
  if (filters.search !== seenUrlSearch) {
    setSeenUrlSearch(filters.search);
    if (filters.search !== text.trim()) {
      setText(filters.search);
    }
  }

  // Debounce: apply the typed text 300 ms after the last keystroke.
  useEffect(() => {
    const trimmed = text.trim();
    if (trimmed === filters.search) {
      return;
    }
    const timer = setTimeout(() => onSearch(trimmed), SEARCH_DEBOUNCE_MS);
    return () => clearTimeout(timer);
  }, [text, filters.search, onSearch]);

  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-2">
        <input
          type="search"
          value={text}
          onChange={(event) => setText(event.target.value)}
          maxLength={120}
          placeholder="Търси по име…"
          aria-label="Търсене по име"
          className="min-w-48 flex-1 rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900"
        />

        <select
          value={filters.role}
          onChange={(event) => onChange({ role: event.target.value })}
          aria-label="Роля"
          className={SELECT_CLASS}
        >
          <option value="">Всички роли</option>
          {options.roles.map((role) => (
            <option key={role.value} value={role.value}>
              {role.label}
            </option>
          ))}
        </select>

        <select
          value={filters.category}
          onChange={(event) => onChange({ category: event.target.value })}
          aria-label="Категория"
          className={SELECT_CLASS}
        >
          <option value="">Всички категории</option>
          {options.categories.map((category) => (
            <option key={category.id} value={category.slug}>
              {category.name}
              {category.tools_count !== undefined &&
                ` (${category.tools_count})`}
            </option>
          ))}
        </select>

        <select
          value={filters.tag}
          onChange={(event) => onChange({ tag: event.target.value })}
          aria-label="Таг"
          className={SELECT_CLASS}
        >
          <option value="">Всички тагове</option>
          {options.tags.map((tag) => (
            <option key={tag.id} value={tag.slug}>
              {tag.name}
            </option>
          ))}
        </select>

        {(hasFilters(filters) || text !== "") && (
          <button
            type="button"
            onClick={() => {
              setText("");
              onClear();
            }}
            className="rounded-md border border-zinc-300 px-3 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-900"
          >
            Изчисти филтрите
          </button>
        )}
      </div>

      {optionsFailed && (
        <p className="text-sm text-zinc-500">
          Филтрите не можаха да се заредят.
        </p>
      )}
    </div>
  );
}
