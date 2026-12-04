"use client";

import { useEffect, useState } from "react";

import { Button } from "@/components/ui/button";
import { Field, Input, Select } from "@/components/ui/field";
import type { Category, RoleOption, Tag } from "@/lib/types";

import { hasFilters, type Filters } from "./query";

export type FilterOptions = {
  roles: RoleOption[];
  categories: Category[];
  tags: Tag[];
};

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

  // Below lg the selects hide behind the "Филтри" button; from lg up they are always shown.
  const [open, setOpen] = useState(false);
  const activeCount = [filters.role, filters.category, filters.tag].filter(
    (value) => value !== "",
  ).length;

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
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end gap-4">
        <Field label="Търсене по име" className="min-w-48 flex-1">
          <Input
            onBackground
            type="search"
            value={text}
            onChange={(event) => setText(event.target.value)}
            maxLength={120}
            placeholder="Търси по име…"
          />
        </Field>

        <Button
          variant="secondary"
          className="lg:hidden"
          aria-expanded={open}
          aria-controls="filter-selects"
          onClick={() => setOpen((value) => !value)}
        >
          {activeCount > 0 ? `Филтри (${activeCount})` : "Филтри"}
        </Button>
      </div>

      <div
        id="filter-selects"
        className={`${open ? "grid" : "hidden"} gap-4 sm:grid-cols-3 lg:grid`}
      >
        <Field label="Роля">
          <Select
            onBackground
            value={filters.role}
            onChange={(event) => onChange({ role: event.target.value })}
          >
            <option value="">Всички роли</option>
            {options.roles.map((role) => (
              <option key={role.value} value={role.value}>
                {role.label}
              </option>
            ))}
          </Select>
        </Field>

        <Field label="Категория">
          <Select
            onBackground
            value={filters.category}
            onChange={(event) => onChange({ category: event.target.value })}
          >
            <option value="">Всички категории</option>
            {options.categories.map((category) => (
              <option key={category.id} value={category.slug}>
                {category.name}
                {category.tools_count !== undefined &&
                  ` (${category.tools_count})`}
              </option>
            ))}
          </Select>
        </Field>

        <Field label="Таг">
          <Select
            onBackground
            value={filters.tag}
            onChange={(event) => onChange({ tag: event.target.value })}
          >
            <option value="">Всички тагове</option>
            {options.tags.map((tag) => (
              <option key={tag.id} value={tag.slug}>
                {tag.name}
              </option>
            ))}
          </Select>
        </Field>
      </div>

      {(hasFilters(filters) || text !== "") && (
        <Button
          variant="ghost"
          className="self-start"
          onClick={() => {
            setText("");
            onClear();
          }}
        >
          Изчисти филтрите
        </Button>
      )}

      {optionsFailed && (
        <p className="text-helper text-text-secondary">
          Филтрите не можаха да се заредят.
        </p>
      )}
    </div>
  );
}
