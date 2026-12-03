# Auth flow

Sanctum SPA (cookie) authentication with headless Fortify. The session lives in an HttpOnly cookie that JavaScript cannot read; no tokens or user data go to localStorage.

1. The browser calls `GET {NEXT_PUBLIC_API_URL}/sanctum/csrf-cookie` (`NEXT_PUBLIC_API_URL=http://localhost:8201`, set in `docker-compose.yml`). Laravel sets the `XSRF-TOKEN` and session cookies.
2. `lib/api.ts` sends every non-GET request with `credentials: "include"` and the header `X-XSRF-TOKEN` (the URL-decoded cookie value). On a 419 (stale token, e.g. the session was deleted) it fetches a fresh cookie and retries once.
3. `POST /login` (Fortify; limited to 5 attempts per minute per email + IP) → 200, or 422 for wrong credentials (the same answer for an unknown email), or 429 with `Retry-After`.
4. `GET /api/user` returns the current user (401 when logged out). `AuthProvider` calls it on load and keeps the result in memory.
5. `POST /logout` ends the session (204).

Frontend route guards (the `/dashboard` redirect to `/login`) are for UX only; the backend is the security boundary. There is no `proxy.ts` on purpose: Laravel also sets a session cookie for guests, so a cookie check in the proxy could not tell logged-in from logged-out.

## Related decisions
Why cookie auth instead of tokens, headless Fortify, and the CORS setup (single fixed origin, `max_age` 0): see [`docs/decisions.md`](../decisions.md). Original spec: [`docs/specs/day-1-auth-and-roles.md`](../specs/day-1-auth-and-roles.md).
