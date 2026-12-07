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
    /** Machine-readable `code` of the JSON body (e.g. "two_factor_required"), or null. */
    public readonly code: string | null = null,
  ) {
    super(message);
    this.name = "ApiError";
  }
}

/** The API's `code` for "this user must set up 2FA first" (403). */
export const TWO_FACTOR_REQUIRED_CODE = "two_factor_required";

/**
 * 403 `two_factor_required`: the user must have 2FA but has no confirmed one. The global
 * handler has already sent them to the setup page; callers can ignore this error.
 */
export class TwoFactorRequiredError extends ApiError {
  constructor(message = "Two-factor authentication is required.") {
    super(403, message, TWO_FACTOR_REQUIRED_CODE);
    this.name = "TwoFactorRequiredError";
  }
}

/** 423 and the user closed the password dialog without confirming: nothing was sent. */
export class PasswordConfirmationCancelledError extends ApiError {
  constructor() {
    super(423, "Password confirmation cancelled.");
    this.name = "PasswordConfirmationCancelledError";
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

/**
 * Global reactions to two answers every part of the app can get. Components register them
 * (this module stays free of React): the auth provider handles 403 `two_factor_required`, the
 * password dialog host handles 423.
 */
type Handlers = {
  /** 403 with code `two_factor_required`: send the user to the 2FA setup. */
  onTwoFactorRequired?: () => void;
  /** 423: ask for the password. Resolves true once it is confirmed, false if cancelled. */
  confirmPassword?: () => Promise<boolean>;
};

const handlers: Handlers = {};

/** Registers handlers; returns a function that removes exactly these again. */
export function configureApiHandlers(next: Handlers): () => void {
  Object.assign(handlers, next);
  return () => {
    for (const key of Object.keys(next) as (keyof Handlers)[]) {
      if (handlers[key] === next[key]) {
        delete handlers[key];
      }
    }
  };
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

  // 423 = Fortify's `password.confirm`: a sensitive action needs the password again. React to
  // the status only (the body text is English). Ask once, then retry the request once; a second
  // 423 is an error like any other.
  if (response.status === 423) {
    const confirmed = (await handlers.confirmPassword?.()) ?? false;
    if (!confirmed) {
      throw new PasswordConfirmationCancelledError();
    }
    response = await send(method, path, body, false);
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
    case 403:
      if (data?.code === TWO_FACTOR_REQUIRED_CODE) {
        handlers.onTwoFactorRequired?.();
        throw new TwoFactorRequiredError(message);
      }
      throw new ApiError(403, message, data?.code ?? null);
    default:
      throw new ApiError(response.status, message, data?.code ?? null);
  }
}

export const api = {
  get: <T>(path: string) => request<T>("GET", path),
  post: <T>(path: string, body?: unknown) => request<T>("POST", path, body),
  put: <T>(path: string, body?: unknown) => request<T>("PUT", path, body),
  patch: <T>(path: string, body?: unknown) => request<T>("PATCH", path, body),
  delete: <T>(path: string) => request<T>("DELETE", path),
};
