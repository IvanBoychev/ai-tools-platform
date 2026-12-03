// Client-side checks for the tool form. They mirror the backend rules
// (StoreToolRequest) only to give fast feedback; the backend stays the authority.

import type { RoleValue } from "@/lib/types";

export const MAX_IMAGES = 5;
export const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
export const MAX_TAGS = 10;
export const MAX_TAG_LENGTH = 40;
export const MAX_CATEGORY_LENGTH = 60;

export const ALLOWED_IMAGE_TYPES = ["image/jpeg", "image/png", "image/webp"];
const ALLOWED_IMAGE_EXTENSIONS = ["jpg", "jpeg", "png", "webp"];

export const LIMITS = {
  name: 120,
  url: 2048,
  documentation_url: 2048,
  description: 1000,
  usage: 20000,
  examples: 20000,
} as const;

export type FieldName =
  | "name"
  | "url"
  | "documentation_url"
  | "description"
  | "usage"
  | "examples"
  | "category_ids"
  | "roles"
  | "tags"
  | "images";

/** Messages per field. `imageFiles` holds errors of single new files (`images.N`). */
export type FieldErrors = Partial<Record<FieldName, string>> & {
  imageFiles?: Record<number, string>;
  /** Errors for keys the form does not know; shown in the general alert. */
  other?: string[];
};

export type ToolValues = {
  name: string;
  url: string;
  documentation_url: string;
  description: string;
  usage: string;
  examples: string;
  categoryIds: number[];
  roles: RoleValue[];
  tags: string[];
};

function isHttpUrl(value: string): boolean {
  try {
    const url = new URL(value);
    return url.protocol === "http:" || url.protocol === "https:";
  } catch {
    return false;
  }
}

export function validateTool(values: ToolValues): FieldErrors {
  const errors: FieldErrors = {};

  const name = values.name.trim();
  if (name === "") {
    errors.name = "Въведи име.";
  } else if (name.length > LIMITS.name) {
    errors.name = `Името не може да е по-дълго от ${LIMITS.name} символа.`;
  }

  const url = values.url.trim();
  if (url === "") {
    errors.url = "Въведи линк.";
  } else if (!isHttpUrl(url) || url.length > LIMITS.url) {
    errors.url = "Линкът трябва да е валиден (http или https).";
  }

  const documentationUrl = values.documentation_url.trim();
  if (
    documentationUrl !== "" &&
    (!isHttpUrl(documentationUrl) || documentationUrl.length > LIMITS.url)
  ) {
    errors.documentation_url =
      "Линкът към документацията трябва да е валиден (http или https).";
  }

  const description = values.description.trim();
  if (description === "") {
    errors.description = "Въведи описание.";
  } else if (description.length > LIMITS.description) {
    errors.description = `Описанието не може да е по-дълго от ${LIMITS.description} символа.`;
  }

  const usage = values.usage.trim();
  if (usage === "") {
    errors.usage = "Опиши как се използва.";
  } else if (usage.length > LIMITS.usage) {
    errors.usage = `Текстът не може да е по-дълъг от ${LIMITS.usage} символа.`;
  }

  if (values.examples.trim().length > LIMITS.examples) {
    errors.examples = `Текстът не може да е по-дълъг от ${LIMITS.examples} символа.`;
  }

  if (values.categoryIds.length === 0) {
    errors.category_ids = "Избери поне една категория.";
  }
  if (values.roles.length === 0) {
    errors.roles = "Избери поне една роля.";
  }
  if (values.tags.length > MAX_TAGS) {
    errors.tags = `Най-много ${MAX_TAGS} тага.`;
  }

  return errors;
}

export function hasErrors(errors: FieldErrors): boolean {
  return (
    Object.keys(errors).some((key) => key !== "imageFiles" && key !== "other") ||
    Object.keys(errors.imageFiles ?? {}).length > 0 ||
    (errors.other?.length ?? 0) > 0
  );
}

const FIELD_NAMES: readonly string[] = [
  "name",
  "url",
  "documentation_url",
  "description",
  "usage",
  "examples",
  "category_ids",
  "roles",
  "tags",
  "images",
];

/**
 * Maps Laravel's 422 `errors` object to form fields.
 * - `images.N`: the N-th new file (index in the `images[]` we sent).
 * - `images`, `remove_image_ids`, `remove_image_ids.N`: the images section
 *   (the "too many images in total" error comes under plain `images`).
 * - `category_ids.N`, `roles.N`, `tags.N`: the field itself.
 * - anything else: the general alert.
 */
export function mapServerErrors(
  serverErrors: Record<string, string[]>,
): FieldErrors {
  const errors: FieldErrors = {};

  for (const [key, messages] of Object.entries(serverErrors)) {
    const message = messages[0];
    if (!message) {
      continue;
    }

    const fileMatch = /^images\.(\d+)$/.exec(key);
    if (fileMatch) {
      errors.imageFiles = {
        ...errors.imageFiles,
        [Number(fileMatch[1])]: message,
      };
      continue;
    }

    const field = key.split(".")[0];
    if (field === "remove_image_ids") {
      errors.images ??= message;
    } else if (FIELD_NAMES.includes(field)) {
      const name = field as FieldName;
      errors[name] ??= message;
    } else {
      errors.other = [...(errors.other ?? []), message];
    }
  }

  return errors;
}

function extensionOf(fileName: string): string {
  const dot = fileName.lastIndexOf(".");
  return dot === -1 ? "" : fileName.slice(dot + 1).toLowerCase();
}

/** Returns a Bulgarian message if the file may not be added, otherwise null. */
export function checkImageFile(file: File): string | null {
  const typeOk = file.type
    ? ALLOWED_IMAGE_TYPES.includes(file.type)
    : ALLOWED_IMAGE_EXTENSIONS.includes(extensionOf(file.name));
  if (!typeOk) {
    return `„${file.name}“: позволени са само JPG, PNG и WebP.`;
  }
  if (file.size > MAX_IMAGE_BYTES) {
    return `„${file.name}“ е по-голям от 5 MB.`;
  }
  return null;
}
