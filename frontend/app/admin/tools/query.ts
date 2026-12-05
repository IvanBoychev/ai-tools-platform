// Filters of /admin/tools. The URL query string is the single source of truth (same pattern as
// app/tools/query.ts). The names are the ones of `GET /api/admin/tools`.

export type AdminFilters = {
  status: string;
  /** Category slug. */
  category: string;
  /** Role of the author. */
  role: string;
  /** Part of the name. */
  q: string;
  page: number;
};

export const EMPTY_ADMIN_FILTERS: AdminFilters = {
  status: "",
  category: "",
  role: "",
  q: "",
  page: 1,
};

/** Reads the filters from a query string; missing values fall back to "empty". */
export function readAdminFilters(params: URLSearchParams): AdminFilters {
  const page = Number.parseInt(params.get("page") ?? "", 10);
  return {
    status: params.get("status") ?? "",
    category: params.get("category") ?? "",
    role: params.get("role") ?? "",
    q: (params.get("q") ?? "").trim(),
    page: Number.isInteger(page) && page > 1 ? page : 1,
  };
}

/** Normalized query string (no "?"): empty values and `page=1` are left out. Used for the URL and the API. */
export function buildAdminQuery(filters: AdminFilters): string {
  const params = new URLSearchParams();
  for (const key of ["status", "category", "role"] as const) {
    if (filters[key] !== "") {
      params.set(key, filters[key]);
    }
  }
  if (filters.q.trim() !== "") {
    params.set("q", filters.q.trim());
  }
  if (filters.page > 1) {
    params.set("page", String(filters.page));
  }
  return params.toString();
}

/** True if any filter (not the page) is set. */
export function hasAdminFilters(filters: AdminFilters): boolean {
  return (
    filters.status !== "" ||
    filters.category !== "" ||
    filters.role !== "" ||
    filters.q !== ""
  );
}
