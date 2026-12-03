// Filters of the /tools list. The URL query string is the single source of truth.

export type Filters = {
  search: string;
  role: string;
  category: string;
  tag: string;
  page: number;
};

export const EMPTY_FILTERS: Filters = {
  search: "",
  role: "",
  category: "",
  tag: "",
  page: 1,
};

/** Reads the filters from a query string; missing or invalid values fall back to "empty". */
export function readFilters(params: URLSearchParams): Filters {
  const page = Number.parseInt(params.get("page") ?? "", 10);
  return {
    search: (params.get("search") ?? "").trim(),
    role: params.get("role") ?? "",
    category: params.get("category") ?? "",
    tag: params.get("tag") ?? "",
    page: Number.isInteger(page) && page > 1 ? page : 1,
  };
}

/**
 * Builds the normalized query string (no leading "?"): empty values and
 * `page=1` are left out, so the same filters always give the same string.
 * Used both for the browser URL and for the API request.
 */
export function buildQuery(filters: Filters): string {
  const params = new URLSearchParams();
  if (filters.search.trim() !== "") {
    params.set("search", filters.search.trim());
  }
  for (const key of ["role", "category", "tag"] as const) {
    if (filters[key] !== "") {
      params.set(key, filters[key]);
    }
  }
  if (filters.page > 1) {
    params.set("page", String(filters.page));
  }
  return params.toString();
}

/** True if any filter (not the page) is set. */
export function hasFilters(filters: Filters): boolean {
  return (
    filters.search !== "" ||
    filters.role !== "" ||
    filters.category !== "" ||
    filters.tag !== ""
  );
}
