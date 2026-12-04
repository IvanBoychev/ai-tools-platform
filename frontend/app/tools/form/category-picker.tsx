"use client";

import { FieldError } from "@/components/ui/field";
import type { Category } from "@/lib/types";

import NewCategoryDialog from "./new-category-dialog";

type Props = {
  categories: Category[];
  selectedIds: number[];
  disabled: boolean;
  error?: string;
  onSelectedChange: (ids: number[]) => void;
  /** A category was created in the dialog: the form adds it to its list. */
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
  function toggle(id: number) {
    onSelectedChange(
      selectedIds.includes(id)
        ? selectedIds.filter((selected) => selected !== id)
        : [...selectedIds, id],
    );
  }

  return (
    <div className="flex flex-col gap-3">
      <div className="grid gap-2 sm:grid-cols-2">
        {categories.map((category) => (
          <label
            key={category.id}
            className="flex items-center gap-2 text-body-compact text-text-primary"
          >
            <input
              type="checkbox"
              checked={selectedIds.includes(category.id)}
              onChange={() => toggle(category.id)}
              disabled={disabled}
              className="focus-ring size-4 accent-interactive"
            />
            {category.name}
          </label>
        ))}
      </div>
      {error && <FieldError role="alert">{error}</FieldError>}

      <NewCategoryDialog
        disabled={disabled}
        onCreated={(category) => {
          onCreated(category);
          onSelectedChange([...selectedIds, category.id]);
        }}
        onUnauthenticated={onUnauthenticated}
      />
    </div>
  );
}
