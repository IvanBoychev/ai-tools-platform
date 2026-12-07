# Auth flow

Sanctum SPA (cookie) authentication with headless Fortify. The session lives in an HttpOnly cookie that JavaScript cannot read; no tokens or user data go to localStorage.

1. The browser calls `GET {NEXT_PUBLIC_API_URL}/sanctum/csrf-cookie` (`NEXT_PUBLIC_API_URL=http://localhost:8201`, set in `docker-compose.yml`). Laravel sets the `XSRF-TOKEN` and session cookies.
2. `lib/api.ts` sends every non-GET request with `credentials: "include"` and the header `X-XSRF-TOKEN` (the URL-decoded cookie value). On a 419 (stale token, e.g. the session was deleted) it fetches a fresh cookie and retries once.
3. `POST /login` (Fortify; limited to 5 attempts per minute per email + IP) → 200, or 422 for wrong credentials (the same answer for an unknown email), or 429 with `Retry-After`.
4. `GET /api/user` returns the current user (401 when logged out). `AuthProvider` calls it on load and keeps the result in memory.
5. `POST /logout` ends the session (204).

Frontend route guards (the `/dashboard` redirect to `/login`) are for UX only; the backend is the security boundary. There is no `proxy.ts` on purpose: Laravel also sets a session cookie for guests, so a cookie check in the proxy could not tell logged-in from logged-out.

## Two-factor authentication (Day 4, Stage 3a)

TOTP through Fortify (`Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])`) with 8 single-use recovery codes. Spec: [`docs/specs/day-4-security.md`](../specs/day-4-security.md) (D2, D3, D9, D10).

**Login with a confirmed 2FA**
1. `POST /login` with the right password → `200 {"two_factor": true}`; the user id waits in the session (`login.id`), nobody is logged in yet. A wrong password is the usual 422 (and `auth.login_failed`).
2. `POST /two-factor-challenge` with `{code}` or `{recovery_code}` → `204` and the user is logged in. Wrong code → `422` (`errors.code` / `errors.recovery_code`). 5 tries per minute per user, then `429` with `Retry-After`, also for a correct code. Without step 1 the challenge is `422`. If the owner reset the user's 2FA after step 1 (or the user has only an unconfirmed setup), the challenge ends with `409 {"message": "Двуфакторната защита е нулирана. Влез отново.", "code": "two_factor_reset"}` (`App\Http\Requests\TwoFactorLoginRequest`), the stored `login.id` is dropped, and the frontend returns to the login form (email kept, password field focused).
3. An accepted TOTP code cannot be used again (Fortify caches it for the window). A recovery code is replaced by a new one when used.

**Setup** (all behind `password.confirm`, answer `423` without a password confirmation in the last 15 minutes: `POST /user/confirm-password {password}` → `201`, 5 wrong passwords per minute per user, then `429`):
`POST /user/two-factor-authentication` (creates an **unconfirmed** secret) → `GET /user/two-factor-qr-code` (`{svg, url}`) and `GET /user/two-factor-secret-key` → `POST /user/confirmed-two-factor-authentication {code}` (only now it counts) → `GET /user/two-factor-recovery-codes`. `POST /user/two-factor-recovery-codes` makes 8 new ones. `DELETE /user/two-factor-authentication` turns it off.

**Who must have it (the policy)**: the owner always; everyone when the setting `two_factor_policy` is `all` (`GET/PUT /api/admin/settings`, `PUT` behind `password.confirm`). The middleware `two-factor.required` is on **every authenticated API route except `GET /api/user`**. A user who must have 2FA and has no *confirmed* one gets `403 {"message", "code": "two_factor_required"}`. Fortify's own routes (logout, password confirmation, the setup above) are not API routes and have no such middleware, so they work for a locked-out user. This allowlist is enforced by tests that walk the route table (`EnsureTwoFactorWhenRequiredTest`): a new API route without the middleware, or a new authenticated Fortify route, fails them.

**Cannot be dropped or swapped when required**: `DELETE /user/two-factor-authentication` → `422` (`App\Actions\Fortify\DisableTwoFactorAuthentication`). `POST /user/two-factor-authentication` with `force=true` is refused while a confirmed 2FA exists (`EnableTwoFactorAuthentication`); Fortify itself would replace the secret and recovery codes and keep `two_factor_confirmed_at`.

**Lost phone and recovery codes**
- Another user: the owner calls `POST /api/admin/users/{user}/two-factor/reset` (password confirmation, not on oneself). Clears secret, codes and confirmation, ends all sessions of that user and rotates their remember-me token (a reset is for a lost or stolen phone); audited as `admin.two_factor_reset`.
- **The only owner is locked out (break-glass)**: someone with shell access runs, from the project root, `docker compose exec backend php artisan user:reset-two-factor owner@example.com` and confirms. It writes `admin.two_factor_reset` with no actor and `{"via": "console"}`. The owner then logs in with the password alone, the API answers `two_factor_required` for everything except setup, and they set 2FA up again.

**Clock drift**: TOTP depends on the container clock. If valid codes fail after a laptop sleep, compare `docker compose exec backend date` with the host clock.

## Two-factor authentication in the frontend (Day 4, Stage 3b)

**Login** (`app/login/login-form.tsx`, `two-factor-challenge.tsx`). `POST /login` → `{"two_factor": true}` switches the same page to the challenge step: a code field (`autocomplete="one-time-code"`, `inputmode="numeric"`), „Използвай код за възстановяване“, „Назад към входа“. All second-step handling is the `METHODS` table in `two-factor-challenge.tsx`; a second method (email OTP, backlog) is one more entry. After either step the app reads `GET /api/user` and goes to `homeFor(user)`: `/dashboard`, or `/profile/security?setup=1` when the user must have 2FA and has none. „Вход“ stays disabled until the guest session probe (`GET /api/user`) has answered, so the CSRF token is always fetched after it (no 419 + retry; this was the "login CSRF order" backlog item).

**Two global reactions, both in `lib/api.ts`, both registered by components with `configureApiHandlers` (the module stays React-free).** They react to the status and the body's `code`, never to message text (the 423 body is English):
- `403` with `code: "two_factor_required"` → the auth provider refreshes the user and sends them to `/profile/security?setup=1`. The call throws `TwoFactorRequiredError`, which callers can ignore.
- `423` (Fortify `password.confirm`) → `ui/password-confirm.tsx` opens one dialog (parallel 423s share one promise), sends `POST /user/confirm-password`, and the original request is retried **once**. Cancel → `PasswordConfirmationCancelledError` (nothing was sent). A second 423 is an ordinary error.

**The route guard prevents refused requests.** `useRequireAuth` returns `status: "loading"` for a user who must set up 2FA, and redirects them. Pages fetch only when `status === "authenticated"`, so a locked-out user makes no request the API would answer with 403. The 403 handler is for the case where the state changed under an open page (the owner switched the policy to `all`). `/profile/security` opts out with `useRequireAuth({ allowTwoFactorSetup: true })`.

**`/profile/security`.** Status; „Включи“ → QR (`<img src="data:image/svg+xml;base64,…">`, never inline SVG) and the key in a read-only field → code → 8 recovery codes shown once (copy, download `.txt`, „Записах ги“ unlocks „Готово“). „Нови кодове“ and „Изключи“ ask first (alertdialog, focus on „Отказ“); „Изключи“ is hidden with an explanation when 2FA is required. The recovery codes live only in this page's state and are dropped on „Готово“ and when the page is left. After a setup the user **had to do** („Готово“), they are taken on to `/dashboard`.

**CORS.** The browser calls Fortify's routes cross-origin too, and they are outside `api/*`: `config/cors.php` lists `two-factor-challenge` and `user/*`. `Tests\Feature\Http\CorsTest` walks the Fortify routes and fails when one is not covered.

**Always JSON (Day 5, Stage 2).** Every path in `config/cors.php` (= every path the browser calls) answers JSON even without `Accept: application/json` (`App\Http\Middleware\ForceJsonResponse`, first in the global stack). Fortify's redirect branches and `password.confirm` would otherwise be a 500 (`route('two-factor.login')` and `route('password.confirm')` do not exist with `views => false`) or a redirect to a page that is not there. The SPA always sent the header, so nothing changes for it; curl, a form post or a probe now get the same status codes as the JSON request. A path added to `cors.php` is forced to JSON too; `AuthRoutesAnswerJsonTest` fails for a route that is in neither list.

## Related decisions
Why cookie auth instead of tokens, headless Fortify, and the CORS setup (single fixed origin, `max_age` 0): see [`docs/decisions.md`](../decisions.md). Original spec: [`docs/specs/day-1-auth-and-roles.md`](../specs/day-1-auth-and-roles.md).
