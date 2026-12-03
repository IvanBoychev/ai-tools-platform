"use client";

import { useState } from "react";

import {
  api,
  ApiError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";
import type { Category } from "@/lib/types";

import { INPUT_CLASS, SECONDARY_BUTTON_CLASS } from "./styles";
import { MAX_CATEGORY_LENGTH } from "./validation";

type Props = {
  categories: Category[];
  selectedIds: number[];
  disabled: boolean;
  error?: string;
  onSelectedChange: (ids: number[]) => void;
  /** A category was created inline: the form adds it to its list. */
  onCreated: (category: Category) => void;
  /** 401 while creating: the session is gone. */
  onUnauthenticated: () => void;
};

export default function CategoryPicker({
  categories,
  selectedIds,
  disabled,
  error,
  onSelectedChange,
  onCreated,
  onUnauthenticated,
}: Props) {
  const [name, setName] = useState("");
  const [creating, setCreating] = useState(false);
  const [createError, setCreateError] = useState<string | null>(null);

  function toggle(id: number) {
    onSelectedChange(
      selectedIds.includes(id)
        ? selectedIds.filter((selected) => selected !== id)
        : [...selectedIds, id],
    );
  }

  async function create() {
    const trimmed = name.trim();
    if (trimmed === "" || creating) {
      return;
    }
    setCreating(true);
    setCreateError(null);
    try {
      const category = await api.post<Category>("/api/categories", {
        name: trimmed,
      });
      onCreated(category);
      onSelectedChange([...selectedIds, category.id]);
      setName("");
    } catch (caught) {
      if (caught instanceof UnauthenticatedError) {
        onUnauthenticated();
      } else if (caught instanceof ValidationError) {
        setCreateError(caught.errors.name?.[0] ?? caught.message);
      } else if (caught instanceof ApiError) {
        setCreateError("Възникна грешка. Опитай отново.");
      } else {
        setCreateError("Няма връзка със сървъра.");
      }
    } finally {
      setCreating(false);
    }
  }

  return (
    <div className="flex flex-col gap-3">
      <div className="grid gap-2 sm:grid-cols-2">
        {categories.map((category) => (
          <label key={category.id} className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={selectedIds.includes(category.id)}
              onChange={() => toggle(category.id)}
              disabled={disabled}
            />
            {category.name}
          </label>
        ))}
      </div>
      {error && (
        <p role="alert" className="text-sm text-red-700 dark:text-red-400">
          {error}
        </p>
      )}

      <div className="flex flex-col gap-1">
        <div className="flex gap-2">
          <input
            type="text"
            value={name}
            onChange={(event) => setName(event.target.value)}
            onKeyDown={(event) => {
              // Enter creates the category; it must not submit the whole form.
              if (event.key === "Enter") {
                event.preventDefault();
                void create();
              }
            }}
            maxLength={MAX_CATEGORY_LENGTH}
            placeholder="Нова категория"
            aria-label="Нова категория"
            disabled={disabled}
            className={INPUT_CLASS}
          />
          <button
            type="button"
            onClick={() => void create()}
            disabled={disabled || creating || name.trim() === ""}
            className={`${SECONDARY_BUTTON_CLASS} shrink-0`}
          >
            {creating ? "Добавяне…" : "Добави"}
          </button>
        </div>
        {createError && (
          <p role="alert" className="text-sm text-red-700 dark:text-red-400">
            {createError}
          </p>
        )}
      </div>
    </div>
  );
}
