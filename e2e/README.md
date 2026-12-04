# e2e: Playwright smoke tests

Browser tests for the main flows (login per role, invalid login, create → find → delete a tool, edit/delete permissions). Chromium only.

**These run on the Windows host, not in Docker.** This is the one documented exception to "never run `npm` on the host" (Day 3 spec, D1): the browser must open `http://localhost:8200` and call the API at `http://localhost:8201`. CORS and cookies are bound to those origins; inside a container `localhost` is the container itself.

## Prerequisites

- Node 20 or newer on the host.
- **The stack must be running.** The config does not start the app (no `webServer`); if it is down, the run stops at once with "Stack is not running".
- The database must be seeded (users and categories).

```powershell
cd "D:\Web Dev\ai-tools-platform"
docker compose up -d
docker compose exec backend php artisan db:seed
```

## Run

```powershell
cd "D:\Web Dev\ai-tools-platform\e2e"
npm ci                              # first time only
npx playwright install chromium     # first time only (downloads the browser)
npm test                            # headless
npm run test:headed                 # watch the browser
npm run report                      # open the last HTML report
npm run typecheck
```

If PowerShell blocks `npm.ps1` (execution policy), use `npm.cmd` / `npx.cmd`.

## How it works

- `workers: 1`: all tests share the dev database.
- **Auth:** the `setup` project (`tests/auth.setup.ts`) logs in once per role through the login form and saves the cookies to `e2e/.auth/<role>.json` (Playwright `storageState`). The other tests start from that file, so they do not log in again (login is rate limited to 5 per minute per email). `.auth/` holds live session cookies and is gitignored.
- **Locators** use roles, labels and visible text (`getByRole`, `getByLabel`, `getByText`), not CSS classes. If a field has no accessible label, fix the label in the app.
- `support/api.ts` talks to the API as a role (using the saved session) only to create and delete test data quickly. What the tests verify goes through the UI.
- The accounts are the seeded local users (`support/users.ts`, password `password`, **local only**). Override the password with the `E2E_PASSWORD` environment variable.

## Test data and leftovers

Tests create tools named `E2E smoke … {timestamp}` and delete them (also in `afterEach`/`afterAll` if a test fails). If a run is killed halfway, leftovers are recognisable by the `E2E smoke` prefix. Remove them:

- in the UI: log in as the owner, search for `E2E smoke` and delete each tool; or
- from the project root:

```powershell
docker compose exec backend php artisan tinker --execute 'App\Models\Tool::where("name", "like", "E2E smoke%")->get()->each->delete();'
```

## Accessibility, role navigation, theme (Day 3 Stage 5)

- `tests/a11y.spec.ts`: axe (`@axe-core/playwright`, WCAG 2.0/2.1/2.2 A + AA) on login, dashboard, tools list, tool detail, new-tool form, profile, users, each in **light and dark**. Fails on `serious` and `critical`; the full violation list is attached to every report.
- **Dark mode is emulated**, not clicked: `page.emulateMedia({ colorScheme })` before `goto`, while the app theme stays "System". Each scan first asserts `<html data-theme>` equals the scheme (`support/theme.ts`).
- `tests/navigation.spec.ts`: owner sees „Потребители“; `frontend` does not and `/users` shows the 403 view; the theme choice persists after reload; short viewports (200 % zoom): at 375×480 the mobile sheet scrolls so „Тъмна“ and „Изход“ are reachable, and at 1280×300 the user menu scrolls to „Изход“. The sheet test logs in fresh as `designer` because „Изход“ ends the session on the server.

## Console-error guard

Every test imports `test` from `support/fixtures.ts`, not from `@playwright/test`. An automatic fixture listens on the whole browser context (all tabs) for `console.error` messages and uncaught page errors (`weberror`), and fails the test at the end if any remain. This catches Next.js "Blocking Route" errors, hydration mismatches and unhandled rejections. The messages are attached as `console-errors.json`.

- **Global ignore list:** empty (`IGNORED` in `fixtures.ts`). Add a pattern only for dev-only noise that is not an app bug, with the reason next to it.
- **Per test:** errors a test provokes on purpose are declared with `test.use({ expectedConsoleErrors: allowErrors(/status of 403.*\/api\/users:\d/) })`. Chromium logs every failed request as `Failed to load resource: … status of N`, so anchor on the status **and** the URL. Currently declared: guest session probe `GET /api/user` → 401 (`GUEST_SESSION_PROBE`), invalid login 422, `/users` as non-owner 403, opening a deleted tool 404.
- A context created by hand (`browser.newContext`) is not covered automatically: use `guardContext(context, testInfo)` and `await guard.finish()`.
- Log in with `gotoLogin(page)` (waits for the guest probe). Submitting the form while that request is in flight gives a stale CSRF token (419, recovered by the app's retry, but reported by the guard).

## Screenshots (not part of `npm test`)

```powershell
npm run screenshots     # 28 PNG in e2e/screenshots/ (gitignored)
```

7 pages × 375 / 1280 px × light / dark, named `{page}-{width}-{theme}.png`.

## Manual checklist (not automatable)

1. **Keyboard only** (do not touch the mouse): `/login` → Tab to Имейл, Парола, Вход, Enter. The skip link „Към съдържанието“ is the first Tab stop and moves focus to the content. Nav → „Инструменти“ → „Добави инструмент“ → fill the form, tick a category with Space, open „Нова категория“, Escape (focus returns to the button), submit with Enter. On the list: type in the search, change „Категория“ with the arrow keys, „Изчисти филтрите“, open a tile with Enter. „Изтрий“ → focus starts on „Отказ“; Escape returns focus to „Изтрий“; again → Tab to „Изтрий“ → Enter → toast and `/tools`. Throughout: the focus outline is always visible, focus never falls back to the page start, nothing traps you outside dialogs.
2. **`prefers-reduced-motion`**: DevTools → Rendering → Emulate CSS `prefers-reduced-motion: reduce` (or Windows: Accessibility → Visual effects → Animation effects off). User menu, mobile sheet, delete dialog, toasts appear without transitions.
3. **Zoom 200 %** (Ctrl + +, 1280 px window): dashboard, list, detail, form, users. No lost or overlapping content, no horizontal scroll, the mobile nav takes over.