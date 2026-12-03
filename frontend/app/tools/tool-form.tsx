"use client";

import { useCallback, useEffect, useRef, useState } from "react";

import { useAuth } from "@/app/auth-provider";
import {
  api,
  ApiError,
  UnauthenticatedError,
  ValidationError,
} from "@/lib/api";
import type { Category, RoleOption, RoleValue, Tool } from "@/lib/types";

import CategoryPicker from "./form/category-picker";
import ImagePicker, { type NewFile } from "./form/image-picker";
import {
  INPUT_CLASS,
  INPUT_INVALID_CLASS,
  PRIMARY_BUTTON_CLASS,
  SECONDARY_BUTTON_CLASS,
} from "./form/styles";
import TagInput, { addTags } from "./form/tag-input";
import {
  hasErrors,
  LIMITS,
  mapServerErrors,
  validateTool,
  type FieldErrors,
  type FieldName,
  type ToolValues,
} from "./form/validation";
import { Forbidden, NotFound } from "./status-views";

type Props = {
  /** Present when editing; the form then starts from this tool. */
  tool?: Tool;
  onSaved: (tool: Tool) => void;
};

type Blocked = "forbidden" | "not-found" | null;

function initialValues(tool: Tool | undefined): ToolValues {
  return {
    name: tool?.name ?? "",
    url: tool?.url ?? "",
    documentation_url: tool?.documentation_url ?? "",
    description: tool?.description ?? "",
    usage: tool?.usage ?? "",
    examples: tool?.examples ?? "",
    categoryIds: tool?.categories.map((category) => category.id) ?? [],
    roles: tool?.roles.map((role) => role.value) ?? [],
    tags: tool?.tags.map((tag) => tag.name) ?? [],
  };
}

/** A copy of `errors` without the given keys (same object if nothing changes). */
function withoutErrors(
  errors: FieldErrors,
  keys: (keyof FieldErrors)[],
): FieldErrors {
  if (keys.every((key) => errors[key] === undefined)) {
    return errors;
  }
  const next = { ...errors };
  for (const key of keys) {
    delete next[key];
  }
  return next;
}

function sortByName(categories: Category[]): Category[] {
  return [...categories].sort((a, b) => a.name.localeCompare(b.name, "bg"));
}

/** Builds the multipart body. Every field is sent: an update replaces the whole tool. */
function buildFormData(
  values: ToolValues,
  newFiles: NewFile[],
  removeIds: number[],
  editing: boolean,
): FormData {
  const data = new FormData();
  data.append("name", values.name.trim());
  data.append("url", values.url.trim());
  // An empty string becomes null on the backend (ConvertEmptyStringsToNull).
  data.append("documentation_url", values.documentation_url.trim());
  data.append("description", values.description.trim());
  data.append("usage", values.usage.trim());
  data.append("examples", values.examples.trim());
  for (const id of values.categoryIds) {
    data.append("category_ids[]", String(id));
  }
  for (const role of values.roles) {
    data.append("roles[]", role);
  }
  for (const tag of values.tags) {
    data.append("tags[]", tag);
  }
  // The order here is the index the backend reports in `images.N` errors.
  for (const { file } of newFiles) {
    data.append("images[]", file);
  }
  if (editing) {
    data.append("_method", "PUT");
    for (const id of removeIds) {
      data.append("remove_image_ids[]", String(id));
    }
  }
  return data;
}

function Field({
  label,
  hint,
  error,
  children,
}: {
  label: string;
  hint?: string;
  error?: string;
  children: React.ReactNode;
}) {
  return (
    <label className="flex flex-col gap-1 text-sm font-medium">
      {label}
      {children}
      {hint && <span className="text-xs font-normal text-zinc-500">{hint}</span>}
      {error && (
        <span
          role="alert"
          className="text-sm font-normal text-red-700 dark:text-red-400"
        >
          {error}
        </span>
      )}
    </label>
  );
}

function Section({
  title,
  children,
}: {
  title: string;
  children: React.ReactNode;
}) {
  return (
    <fieldset className="flex flex-col gap-3">
      <legend className="mb-1 text-sm font-medium">{title}</legend>
      {children}
    </fieldset>
  );
}

export default function ToolForm({ tool, onSaved }: Props) {
  const { refresh } = useAuth();
  const editing = tool !== undefined;

  const [values, setValues] = useState<ToolValues>(() => initialValues(tool));
  const [tagDraft, setTagDraft] = useState("");
  const [newFiles, setNewFiles] = useState<NewFile[]>([]);
  const [removeIds, setRemoveIds] = useState<number[]>([]);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);
  const [blocked, setBlocked] = useState<Blocked>(null);

  // A ref, not only state: it blocks a second submit in the same tick, before
  // React re-renders with `pending`.
  const submitting = useRef(false);
  const summaryRef = useRef<HTMLDivElement>(null);
  const [attempt, setAttempt] = useState(0);

  const [roles, setRoles] = useState<RoleOption[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [optionsFailed, setOptionsFailed] = useState(false);
  const [optionsReload, setOptionsReload] = useState(0);

  // Roles and categories for the checkboxes.
  useEffect(() => {
    let cancelled = false;
    Promise.all([
      api.get<RoleOption[]>("/api/roles"),
      api.get<Category[]>("/api/categories"),
    ])
      .then(([loadedRoles, loadedCategories]) => {
        if (!cancelled) {
          setRoles(loadedRoles);
          setCategories(loadedCategories);
          setOptionsFailed(false);
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        if (error instanceof UnauthenticatedError) {
          void refresh();
        } else {
          setOptionsFailed(true);
        }
      });
    return () => {
      cancelled = true;
    };
  }, [optionsReload, refresh]);

  // Move focus to the summary when a submit finds problems.
  useEffect(() => {
    if (attempt > 0) {
      summaryRef.current?.focus();
    }
  }, [attempt]);

  const handleUnauthenticated = useCallback(() => void refresh(), [refresh]);

  /** Updates a value and clears the error of the field it belongs to. */
  function change<K extends keyof ToolValues>(
    key: K,
    value: ToolValues[K],
    errorField?: FieldName,
  ) {
    setValues((current) => ({ ...current, [key]: value }));
    const field = errorField ?? (key as FieldName);
    setErrors((current) => withoutErrors(current, [field]));
  }

  function clearImageErrors() {
    setErrors((current) => withoutErrors(current, ["images", "imageFiles"]));
  }

  function toggleRole(role: RoleValue) {
    change(
      "roles",
      values.roles.includes(role)
        ? values.roles.filter((selected) => selected !== role)
        : [...values.roles, role],
    );
  }

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (submitting.current) {
      return;
    }

    // Text left in the tag box counts as a tag.
    const flushed = addTags(values.tags, tagDraft);
    const finalValues: ToolValues = { ...values, tags: flushed.tags };
    if (flushed.problem === null) {
      setValues(finalValues);
      setTagDraft("");
    }

    const clientErrors = validateTool(finalValues);
    if (flushed.problem !== null) {
      clientErrors.tags = flushed.problem;
    }
    setFormError(null);
    if (hasErrors(clientErrors)) {
      setErrors(clientErrors);
      setAttempt((count) => count + 1);
      return;
    }

    submitting.current = true;
    setPending(true);
    setErrors({});
    try {
      const saved = editing
        ? await api.post<Tool>(
            `/api/tools/${tool.id}`,
            buildFormData(finalValues, newFiles, removeIds, true),
          )
        : await api.post<Tool>(
            "/api/tools",
            buildFormData(finalValues, newFiles, removeIds, false),
          );
      // Stay "submitting" on success: the page navigates away, and a second
      // click in the meantime must not save again.
      onSaved(saved);
      return;
    } catch (caught) {
      if (caught instanceof UnauthenticatedError) {
        void refresh();
      } else if (caught instanceof ValidationError) {
        setErrors(mapServerErrors(caught.errors));
        setAttempt((count) => count + 1);
      } else if (caught instanceof ApiError && caught.status === 403) {
        setBlocked("forbidden");
      } else if (caught instanceof ApiError && caught.status === 404) {
        setBlocked("not-found");
      } else if (caught instanceof ApiError && caught.status === 413) {
        setFormError(
          "Заявката е твърде голяма (общо до 30 MB). Премахни някоя снимка.",
        );
      } else if (caught instanceof ApiError) {
        setFormError("Възникна грешка. Опитай отново.");
      } else {
        // fetch() itself failed. A 413 from Nginx also ends up here: it has no
        // CORS headers, so the browser hides the status.
        setFormError(
          newFiles.length > 0
            ? "Няма връзка със сървъра или снимките са твърде големи."
            : "Няма връзка със сървъра.",
        );
      }
      submitting.current = false;
      setPending(false);
    }
  }

  if (blocked === "forbidden") {
    return <Forbidden />;
  }
  if (blocked === "not-found") {
    return <NotFound />;
  }

  const keptImages = tool?.images ?? [];
  const summaryVisible =
    formError !== null || (attempt > 0 && hasErrors(errors));
  const invalid = (field: FieldName) =>
    errors[field] ? INPUT_INVALID_CLASS : "";

  return (
    <form onSubmit={handleSubmit} noValidate className="flex flex-col gap-6">
      <h1 className="text-2xl font-semibold tracking-tight">
        {editing ? "Редакция на инструмент" : "Нов инструмент"}
      </h1>

      {summaryVisible && (
        <div
          ref={summaryRef}
          tabIndex={-1}
          role="alert"
          className="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
        >
          {formError ?? "Провери маркираните полета."}
          {errors.other?.map((message) => (
            <p key={message}>{message}</p>
          ))}
        </div>
      )}

      <fieldset disabled={pending} className="flex flex-col gap-6">
        <Field label="Име" error={errors.name}>
          <input
            type="text"
            value={values.name}
            onChange={(event) => change("name", event.target.value)}
            maxLength={LIMITS.name}
            aria-invalid={errors.name ? true : undefined}
            className={`${INPUT_CLASS} ${invalid("name")}`}
          />
        </Field>

        <Field label="Линк" error={errors.url}>
          <input
            type="url"
            value={values.url}
            onChange={(event) => change("url", event.target.value)}
            maxLength={LIMITS.url}
            placeholder="https://"
            aria-invalid={errors.url ? true : undefined}
            className={`${INPUT_CLASS} ${invalid("url")}`}
          />
        </Field>

        <Field
          label="Линк към документация (по избор)"
          error={errors.documentation_url}
        >
          <input
            type="url"
            value={values.documentation_url}
            onChange={(event) =>
              change("documentation_url", event.target.value)
            }
            maxLength={LIMITS.documentation_url}
            placeholder="https://"
            aria-invalid={errors.documentation_url ? true : undefined}
            className={`${INPUT_CLASS} ${invalid("documentation_url")}`}
          />
        </Field>

        <Field
          label="Описание"
          hint="Кратък текст без форматиране, показва се в картата."
          error={errors.description}
        >
          <textarea
            value={values.description}
            onChange={(event) => change("description", event.target.value)}
            maxLength={LIMITS.description}
            rows={3}
            aria-invalid={errors.description ? true : undefined}
            className={`${INPUT_CLASS} ${invalid("description")}`}
          />
        </Field>

        <Field
          label="Как се използва"
          hint="Поддържа Markdown."
          error={errors.usage}
        >
          <textarea
            value={values.usage}
            onChange={(event) => change("usage", event.target.value)}
            maxLength={LIMITS.usage}
            rows={8}
            aria-invalid={errors.usage ? true : undefined}
            className={`${INPUT_CLASS} font-mono ${invalid("usage")}`}
          />
        </Field>

        <Field
          label="Реални примери (по избор)"
          hint="Поддържа Markdown."
          error={errors.examples}
        >
          <textarea
            value={values.examples}
            onChange={(event) => change("examples", event.target.value)}
            maxLength={LIMITS.examples}
            rows={6}
            aria-invalid={errors.examples ? true : undefined}
            className={`${INPUT_CLASS} font-mono ${invalid("examples")}`}
          />
        </Field>

        <Section title="Категории">
          {optionsFailed ? (
            <div className="flex flex-col items-start gap-2 text-sm">
              <p className="text-red-700 dark:text-red-400">
                Категориите и ролите не можаха да се заредят.
              </p>
              <button
                type="button"
                onClick={() => setOptionsReload((count) => count + 1)}
                className={SECONDARY_BUTTON_CLASS}
              >
                Опитай отново
              </button>
            </div>
          ) : (
            <CategoryPicker
              categories={categories}
              selectedIds={values.categoryIds}
              disabled={pending}
              error={errors.category_ids}
              onSelectedChange={(ids) => change("categoryIds", ids, "category_ids")}
              onCreated={(category) =>
                setCategories((current) => sortByName([...current, category]))
              }
              onUnauthenticated={handleUnauthenticated}
            />
          )}
        </Section>

        <Section title="Препоръчани роли">
          <div className="grid gap-2 sm:grid-cols-3">
            {roles.map((role) => (
              <label key={role.value} className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  checked={values.roles.includes(role.value)}
                  onChange={() => toggleRole(role.value)}
                />
                {role.label}
              </label>
            ))}
          </div>
          {errors.roles && (
            <p role="alert" className="text-sm text-red-700 dark:text-red-400">
              {errors.roles}
            </p>
          )}
        </Section>

        <Section title="Тагове (по избор)">
          <TagInput
            tags={values.tags}
            draft={tagDraft}
            onDraftChange={setTagDraft}
            onTagsChange={(tags) => change("tags", tags)}
            error={errors.tags}
          />
        </Section>

        <Section title="Снимки (по избор)">
          <ImagePicker
            existing={keptImages}
            removeIds={removeIds}
            newFiles={newFiles}
            disabled={pending}
            error={errors.images}
            fileErrors={errors.imageFiles}
            onRemoveIdsChange={(ids) => {
              setRemoveIds(ids);
              clearImageErrors();
            }}
            onFilesChange={(files) => {
              setNewFiles(files);
              clearImageErrors();
            }}
          />
        </Section>
      </fieldset>

      <div className="flex gap-2">
        <button
          type="submit"
          disabled={pending || (roles.length === 0 && !optionsFailed)}
          className={PRIMARY_BUTTON_CLASS}
        >
          {pending
            ? "Запазване…"
            : editing
              ? "Запази промените"
              : "Добави инструмента"}
        </button>
      </div>
    </form>
  );
}
