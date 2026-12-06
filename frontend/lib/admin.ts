// Texts and small helpers of the admin panel (UI text is Bulgarian).

import type { AuditLogEntry, ToolStatusValue } from "@/lib/types";

/** Bulgarian name of each `App\Enums\AuditAction`. An unknown action is shown as it is. */
export const AUDIT_ACTION_LABELS: Record<string, string> = {
  "tool.created": "Добавен инструмент",
  "tool.updated": "Променен инструмент",
  "tool.deleted": "Изтрит инструмент",
  "tool.approved": "Одобрен инструмент",
  "tool.rejected": "Отказан инструмент",
  "comment.deleted_by_owner": "Изтрит коментар (модерация)",
  "auth.login": "Вход",
  "auth.login_failed": "Неуспешен вход",
  "auth.logout": "Изход",
  "auth.two_factor_challenge_failed": "Грешен код за 2FA",
  "auth.recovery_code_used": "Използван код за възстановяване",
  "auth.two_factor_enabled": "Включена 2FA",
  "auth.two_factor_disabled": "Изключена 2FA",
  "auth.recovery_codes_regenerated": "Нови кодове за възстановяване",
  "admin.two_factor_reset": "Нулирана 2FA на потребител",
  "settings.updated": "Променена настройка",
};

export function auditActionLabel(action: string): string {
  return Object.hasOwn(AUDIT_ACTION_LABELS, action)
    ? AUDIT_ACTION_LABELS[action]
    : action;
}

/** The action filter: the API matches a prefix of the action. */
export const AUDIT_GROUPS: { value: string; label: string }[] = [
  { value: "auth.", label: "Вход и 2FA" },
  { value: "tool.", label: "Инструменти" },
  { value: "comment.", label: "Коментари" },
  { value: "admin.", label: "Администрация" },
  { value: "settings.", label: "Настройки" },
];

const STATUS_LABELS: Record<ToolStatusValue, string> = {
  pending: "Чака одобрение",
  approved: "Одобрен",
  rejected: "Отказан",
};

/** Options of the status filter, in the order of the review flow. */
export const STATUS_OPTIONS: { value: ToolStatusValue; label: string }[] = [
  { value: "pending", label: STATUS_LABELS.pending },
  { value: "approved", label: STATUS_LABELS.approved },
  { value: "rejected", label: STATUS_LABELS.rejected },
];

/** Names of the form fields and relations in `tool.updated` → `metadata.changed`. */
const FIELD_LABELS: Record<string, string> = {
  name: "име",
  url: "адрес",
  description: "описание",
  documentation_url: "документация",
  usage: "как се използва",
  examples: "примери",
  categories: "категории",
  roles: "роли",
  tags: "тагове",
  images: "снимки",
};

const POLICY_LABELS: Record<string, string> = {
  owner: "само собственикът",
  all: "всички потребители",
};

/** The label for `key` if it is one of the map's own keys (not `constructor` and the like), else null. */
function known(map: Record<string, string>, key: unknown): string | null {
  return typeof key === "string" && Object.hasOwn(map, key) ? map[key] : null;
}

function statusLabel(value: unknown): string | null {
  return known(STATUS_LABELS, value);
}

/**
 * The short „Детайли“ of an audit row: a whitelist over `metadata`. Only the keys known here are
 * read, and only as short strings; anything else (and any unexpected type) is skipped. The raw
 * metadata is never rendered.
 */
export function auditDetails(entry: AuditLogEntry): string[] {
  const metadata = entry.metadata;
  if (metadata === null || typeof metadata !== "object") {
    return [];
  }
  const details: string[] = [];

  if (typeof metadata.reason === "string" && metadata.reason.trim() !== "") {
    details.push(`Причина: ${metadata.reason}`);
  }

  if (Array.isArray(metadata.changed)) {
    const fields = metadata.changed
      .map((field) => known(FIELD_LABELS, field))
      .filter((label): label is string => label !== null);
    if (fields.length > 0) {
      details.push(`Променено: ${fields.join(", ")}`);
    }
  }

  const status = metadata.status;
  if (typeof status === "string") {
    // `tool.created` and `tool.deleted` write just the status the tool had.
    const label = statusLabel(status);
    if (label !== null) {
      details.push(`Статус: ${label}`);
    }
  } else if (status !== null && typeof status === "object") {
    const { old: from, new: to } = status as { old?: unknown; new?: unknown };
    const fromLabel = statusLabel(from);
    const toLabel = statusLabel(to);
    // A pending tool that stays pending after an edit is not a change worth showing.
    if (fromLabel !== null && toLabel !== null && from !== to) {
      details.push(`Статус: ${fromLabel} → ${toLabel}`);
    }
  }

  // `comment.deleted_by_owner` writes ids only, never the text: the comment's id and its author's id
  // (null once that account is removed). Read only as whole numbers.
  if (entry.action.startsWith("comment.")) {
    if (Number.isInteger(metadata.comment_id)) {
      details.push(`Коментар №${metadata.comment_id}`);
    }
    if (Number.isInteger(metadata.author_id)) {
      details.push(`Автор №${metadata.author_id}`);
    } else if (metadata.author_id === null) {
      details.push("Автор: изтрит потребител");
    }
  }

  if (metadata.key === "two_factor_policy") {
    const fromLabel = known(POLICY_LABELS, metadata.old);
    const toLabel = known(POLICY_LABELS, metadata.new);
    if (fromLabel !== null && toLabel !== null) {
      details.push(`2FA политика: ${fromLabel} → ${toLabel}`);
    }
  }

  if (metadata.via === "console") {
    details.push("Чрез конзолата");
  }

  return details;
}

/** `5.12.2026 г., 18:29:24 ч.` (the browser's time zone). */
export function formatDateTime(value: string): string {
  return new Date(value).toLocaleString("bg-BG", {
    dateStyle: "short",
    timeStyle: "medium",
  });
}

export function formatDate(value: string): string {
  return new Date(value).toLocaleDateString("bg-BG");
}
