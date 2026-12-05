// Filters of /admin/audit. The URL query string is the single source of truth.
// The names are the ones of `GET /api/admin/audit-logs`.

export type AuditFilters = {
  /** An action group, e.g. `auth.` (a prefix of the action). */
  action: string;
  /** User id. */
  user: string;
  page: number;
};

export const EMPTY_AUDIT_FILTERS: AuditFilters = {
  action: "",
  user: "",
  page: 1,
};

export function readAuditFilters(params: URLSearchParams): AuditFilters {
  const page = Number.parseInt(params.get("page") ?? "", 10);
  return {
    action: params.get("action") ?? "",
    user: params.get("user") ?? "",
    page: Number.isInteger(page) && page > 1 ? page : 1,
  };
}

/** Normalized query string (no "?"): empty values and `page=1` are left out. */
export function buildAuditQuery(filters: AuditFilters): string {
  const params = new URLSearchParams();
  if (filters.action !== "") {
    params.set("action", filters.action);
  }
  if (filters.user !== "") {
    params.set("user", filters.user);
  }
  if (filters.page > 1) {
    params.set("page", String(filters.page));
  }
  return params.toString();
}

export function hasAuditFilters(filters: AuditFilters): boolean {
  return filters.action !== "" || filters.user !== "";
}
