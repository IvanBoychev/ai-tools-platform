// Small fetch wrapper for the Laravel backend (Sanctum SPA cookie auth).
// Browser-side only: it reads document.cookie for the CSRF token.
// No tokens or user data are stored anywhere (no localStorage); the session lives in an HttpOnly cookie.

// Must be referenced literally so Next.js can inline it at build time.
const API_URL = process.env.NEXT_PUBLIC_API_URL;

type Method = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
  ) {
    super(message);
    this.name = "ApiError";
  }
}

/** 401: not logged in (or session expired). */
export class UnauthenticatedError extends ApiError {
  constructor(message = "Unauthenticated.") {
    super(401, message);
    this.name = "UnauthenticatedError";
  }
}

/** 422: validation failed (for login: wrong credentials). */
export class ValidationError extends ApiError {
  constructor(
    message: string,
    public readonly errors: Record<string, string[]>,
  ) {
    super(422, message);
    this.name = "ValidationError";
  }
}

/** 429: too many requests (login rate limiting). */
export class TooManyRequestsError extends ApiError {
  constructor(
    message = "Too many requests.",
    /** Seconds until the client may retry (Retry-After header), or null if unknown. */
    public readonly retryAfter: number | null = null,
  ) {
    super(429, message);
    this.name = "TooManyRequestsError";
  }
}

/** Parses a Retry-After header given in seconds; null if missing or not a number. */
function parseRetryAfter(value: string | null): number | null {
  if (value === null) {
    return null;
  }
  const seconds = Number.parseInt(value, 10);
  return Number.isNaN(seconds) ? null : seconds;
}

function getBaseUrl(): string {
  if (!API_URL) {
    throw new Error("NEXT_PUBLIC_API_URL is not set.");
  }
  return API_URL;
}

/** Reads the URL-encoded XSRF-TOKEN cookie set by Laravel and decodes it. */
function readXsrfToken(): string | null {
  const match = document.cookie
    .split("; ")
    .find((row) => row.startsWith("XSRF-TOKEN="));
  return match ? decodeURIComponent(match.slice("XSRF-TOKEN=".length)) : null;
}

/**
 * Makes sure the XSRF-TOKEN cookie exists, requesting it from Laravel if not.
 * With `refresh` it always requests a new one (used after a 419 = stale token).
 */
async function ensureCsrfCookie(refresh = false): Promise<string> {
  const existing = readXsrfToken();
  if (existing && !refresh) {
    return existing;
  }
  await fetch(`${getBaseUrl()}/sanctum/csrf-cookie`, {
    credentials: "include",
    headers: { Accept: "application/json" },
  });
  const token = readXsrfToken();
  if (!token) {
    throw new Error("Could not obtain the CSRF cookie.");
  }
  return token;
}

async function send(
  method: Method,
  path: string,
  body: unknown,
  refreshCsrf: boolean,
): Promise<Response> {
  const headers: Record<string, string> = { Accept: "application/json" };

  if (method !== "GET") {
    headers["X-XSRF-TOKEN"] = await ensureCsrfCookie(refreshCsrf);
  }
  // FormData is sent as is, WITHOUT a Content-Type: the browser sets
  // multipart/form-data together with the boundary.
  const isFormData = body instanceof FormData;
  if (body !== undefined && !isFormData) {
    headers["Content-Type"] = "application/json";
  }

  return fetch(`${getBaseUrl()}${path}`, {
    method,
    credentials: "include",
    headers,
    body:
      body === undefined ? undefined : isFormData ? body : JSON.stringify(body),
  });
}

async function request<T>(
  method: Method,
  path: string,
  body?: unknown,
): Promise<T> {
  let response = await send(method, path, body, false);

  // 419 = CSRF token mismatch (stale XSRF-TOKEN cookie, e.g. expired session
  // or reset DB). Fetch a fresh cookie and retry exactly once.
  if (response.status === 419) {
    response = await send(method, path, body, true);
  }

  if (response.ok) {
    // 204 No Content (e.g. logout) has no body.
    return (response.status === 204 ? undefined : await response.json()) as T;
  }

  const data = await response.json().catch(() => ({}));
  const message: string = data?.message ?? response.statusText;

  switch (response.status) {
    case 401:
      throw new UnauthenticatedError(message);
    case 422:
      throw new ValidationError(message, data?.errors ?? {});
    case 429:
      throw new TooManyRequestsError(
        message,
        parseRetryAfter(response.headers.get("Retry-After")),
      );
    default:
      throw new ApiError(response.status, message);
  }
}

export const api = {
  get: <T>(path: string) => request<T>("GET", path),
  post: <T>(path: string, body?: unknown) => request<T>("POST", path, body),
  delete: <T>(path: string) => request<T>("DELETE", path),
};
