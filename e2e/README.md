# e2e: Playwright test suite

Browser tests for the main flows (login per role, invalid login, create → find → delete a tool, edit/delete permissions). Chromium only.

**These run on the Windows host, not in Docker.** This is the one documented exception to "never run `npm` on the host" (Day 3 spec, D1): the browser must open `http://localhost:8200` and call the API at `http://localhost:8201`. CORS and cookies are bound to those origins; inside a container `localhost` is the container itself.

## Prerequisites

- Node 24 on the host (the same major as the frontend container).
- **The stack must be running.** The config does not start the app (no `webServer`); if it is down, the run stops at once with "Stack is not running".
- The database must be seeded (users and categories).

```powershell
cd "D:\Web Dev\ai-tools-platform"
docker compose up -d
docker compose exec backend php artisan db:seed
```

## In CI

The `e2e` job in `.github/workflows/ci.yml` (not a required check) runs the same suite on a Linux runner: `docker compose up -d --build`, migrate + seed, a warm-up of the dev server, then one `npx playwright test` (150 tests, no retries). The runner is the "host", so nothing differs from the Windows run. On failure the HTML report, traces and container logs are uploaded as the artifact `e2e-failure` (7 days; `.auth/` is never included). Re-running a failed job starts a fresh stack, so the login throttle and the TOTP replay wait are not a problem; do not add retries to the config. Decisions: `docs/decisions.md`, "Stage 6: e2e in CI".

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

- `tests/a11y.spec.ts`: axe (`@axe-core/playwright`, WCAG 2.0/2.1/2.2 A + AA) on login, dashboard, tools list, tool detail, new-tool form, profile, profile/security, users, and the four admin pages (Day 4 Stage 4), each in **light and dark**, plus the login **challenge step** (Day 4). Fails on `serious` and `critical`; the full violation list is attached to every report.
- `tests/a11y-overlays.spec.ts`: the same axe gate with something **open over the page** (Carbon audit T1, Day 5 Stage 3b): user menu, mobile sheet (375 px), category dialog, confirm and delete alertdialogs, the password dialog (a 423 is forced with `page.route`), the toast, and the edit form, each in **light and dark**. It uses the stored owner session only (no new logins) and never confirms a destructive dialog.
- Stage 3b-2 additions: the sheet test also asserts the first nav link has focus on open and that Esc returns it to „Меню“ (S1). The **error toast** test (S2) makes the clipboard refuse and mocks both `/user/two-factor-recovery-codes` calls (the owner's real codes are never replaced), checks the toast is still there after 6 s, the region name „Известия“, axe with it open, then **Alt+T → Tab → Tab** to the close button and Enter. `a11y.spec.ts` also runs the axe `heading-order` rule on every page (`checkHeadingOrder` in `support/a11y.ts`; any violation fails, it is not part of the serious/critical gate).
- **Dark mode is emulated**, not clicked: `page.emulateMedia({ colorScheme })` before `goto`, while the app theme stays "System". Each scan first asserts `<html data-theme>` equals the scheme (`support/theme.ts`).
- `tests/navigation.spec.ts`: owner sees „Потребители“; `frontend` does not and `/users` shows the 403 view; the theme choice persists after reload; short viewports (200 % zoom): at 375×480 the mobile sheet scrolls so „Тъмна“ and „Изход“ are reachable, and at 1280×300 the user menu scrolls to „Изход“. The sheet test logs in fresh as `designer` because „Изход“ ends the session on the server.

## Console-error guard

Every test imports `test` from `support/fixtures.ts`, not from `@playwright/test`. An automatic fixture listens on the whole browser context (all tabs) for `console.error` messages and uncaught page errors (`weberror`), and fails the test at the end if any remain. This catches Next.js "Blocking Route" errors, hydration mismatches and unhandled rejections. The messages are attached as `console-errors.json`.

- **Global ignore list:** empty (`IGNORED` in `fixtures.ts`). Add a pattern only for dev-only noise that is not an app bug, with the reason next to it.
- **Per test:** errors a test provokes on purpose are declared with `test.use({ expectedConsoleErrors: allowErrors(/status of 403.*\/api\/users:\d/) })`. Chromium logs every failed request as `Failed to load resource: … status of N`, so anchor on the status **and** the URL. Currently declared: guest session probe `GET /api/user` → 401 (`GUEST_SESSION_PROBE`), invalid login 422, `/users` as non-owner 403, opening a deleted tool 404.
- A context created by hand (`browser.newContext`) is not covered automatically: use `guardContext(context, testInfo)` and `await guard.finish()`.
- Log in with `gotoLogin(page)` / `submitCredentials(page, email)` (they wait for the guest probe). Since Day 4 the login form keeps „Вход“ disabled until that probe has answered, so the CSRF token is always fetched after it (no 419 + retry any more); the wait stays as a guard.

## Other specs

- `tests/home.spec.ts`: `/` redirects (guest → `/login`, user → their home).
- `tests/not-found.spec.ts`: the Bulgarian 404 page.
- `tests/status-visibility.spec.ts`: who sees a pending or rejected tool (author, owner, others; 404 for hidden ones) and the approved-only catalogue.
- `tests/admin-settings-draft.spec.ts`: the unsaved draft on `/admin/settings` is reset when you leave and come back.
- `tests/tools.spec.ts`: create → find → edit → delete a tool, and the edit/delete permissions.
- `tests/navigation.spec.ts`, `tests/a11y.spec.ts`, `tests/a11y-overlays.spec.ts`: role-based nav, theme, axe scans.

## Two-factor authentication (Day 4, Stage 3b)

The seeded owner has a confirmed 2FA with the fixed, public dev secret `AITOOLSDEVOWNER2` (`UserSeeder::OWNER_TOTP_SECRET`; override with `E2E_OWNER_TOTP_SECRET`). `docker compose exec backend php artisan db:seed --class=UserSeeder` puts every account back into its seed 2FA state (the owner on; nobody else).

- **Owner login** (`tests/auth.setup.ts`): password → challenge → TOTP code from `support/totp.ts` (`otplib`). The setup also restores the policy to `owner` if a killed run left it on `all`.
- **Replay protection.** Fortify remembers every accepted code and accepts it again only for a newer 30 s step. `freshTotp()` keeps the last step it handed out in `e2e/.auth/totp-state.json` (gitignored) and waits for the next step when asked twice inside one. So `npx playwright test --project=setup` run twice in a row works, the second run just takes up to ~30 s longer. The file is not a lock: there is one worker, and **only the owner login in `auth.setup.ts` may submit a valid owner code**. Every other test uses a code that is wrong for the previous, current and next step (`invalidTotp()`), and the axe scans of the challenge step stop at the visible challenge and never submit anything.
- **Login budget per minute** (the limit is 5 per email + IP): the owner uses 1 (setup) + 1 (wrong-code test) + 2 (axe challenge scans, light and dark) = 4 per full run. A second full run needs a pause of about a minute (it is not needed for `--project=setup`: 1 owner login per run). `twofa@qa.local` has its own budget of 5 per minute: the `/users` reset test in `admin.spec.ts` uses 3 (its own page, the guest browser at the code step, the login after the reset), the 2FA lifecycle 2 and the two QR tests 1 each, and the policy test 1. In a full run other specs run in between; a subset that puts `admin.spec.ts` and `two-factor.spec.ts` back to back (e.g. only `auth`, `two-factor` and `admin`) can get a 429 on the QR tests' login. Pause a minute between such runs (the failure shows as „received /login“ after the login click and a 429 console error on `/login`).
- `tests/two-factor.spec.ts`: the lifecycle on `twofa@qa.local` in one test with steps (log in → „Сигурност“ from the user menu → „Включи“ → password dialog, wrong password first → QR `<img>` and key → wrong code, then the right one → 8 recovery codes, „Готово“ locked until „Записах ги“ → log out → log in **with a recovery code** → „Изключи“ → password dialog again). The account never logs in with a TOTP code, so it cannot disturb the owner's replay protection. `beforeAll`/`afterAll` reset it through the owner API. Also: the owner's wrong code, and the owner's security page (on, no „Изключи“, explanation).
- `tests/two-factor-policy.spec.ts` runs in its **own project `policy`, last** (`dependencies: ['chromium']`): while the policy is `all`, every account without 2FA is locked out, so nothing else may run then. Its `afterAll` sets the policy back to `owner` and resets `twofa@qa.local`. Tests: a user already on a page when the policy changes is sent to `/profile/security?setup=1` by the first refused request (403 handler); opening a page as a locked-out user redirects **without a single refused request** (no declared errors); logging in as `twofa` lands on the setup, and after „Готово“ goes on to the dashboard.
- Declared console errors (per test, never global): the password-confirmation 423 on `…/user/two-factor-authentication` (a fresh session has not confirmed its password: this is the app's trigger for the password dialog), 422 on `…/user/confirm-password` and `…/user/confirmed-two-factor-authentication` (typed wrong on purpose), 422 on `…/two-factor-challenge`, 403 under `/api/` in the policy test.
- **Clock drift:** TOTP depends on the container clock. After a laptop sleep WSL2 can drift; if valid codes fail, compare `docker compose exec backend date -u` with the host clock.

## Admin panel (Day 4, Stage 4)

- `tests/admin.spec.ts` (owner, unless noted). Tools are created through the API as `frontend` (so they are **pending**) with `E2E smoke admin …` names, and deleted in `afterEach`.
  - **Approve:** a pending tool is 404 for `qa` → „Одобри“ in the queue → toast, row gone, 200 for `qa`, the nav badge and „Чакащи (N)“ count down.
  - **Reject:** the reason is required (error, then the `N / 500` counter); the author (second browser, guarded with `guardContext`) sees „Отказан“, the reason and the „редактираш → ново одобрение“ link, and the tag on `/profile`; the audit log row shows the reason and „Чака одобрение → Отказан“ (never raw JSON).
  - **409:** the author edits through the API after the owner opened the queue; „Одобри“ shows the „променен, докато го преглеждаше“ notice, the tool stays pending, the list reloads, the second try approves. The 409 is declared per test. A 1.1 s wait before the edit: `updated_at` has a one-second precision.
  - **From the list:** `/admin/tools?status=…&q=…` → the name links to the tool page → approve, takedown (with a reason), approve again; the banner copy differs for the owner and the author.
  - **Access:** the owner sees „Администрация“ and its sub-navigation; `qa` does not, and `/admin` shows the 403 view (declared 403).
  - **`/users`:** `twofa@qa.local` turns 2FA on in the test's own page; the owner (second browser) resets it with „Нулирай 2FA“ (alertdialog focuses „Отказ“; never offered for oneself). Whether the password dialog appears depends on whether the shared owner session confirmed its password in the last 15 minutes, so `confirmPasswordIfAsked` handles both and the 423 is declared. **Reset under an open challenge (Day 5 Stage 2):** a third, guest browser of the same user stops at the code step before the owner resets; its code afterwards (any value, there is no secret) gets 409 `two_factor_reset` (declared), the challenge disappears and the login form returns with the alert „Двуфакторната защита е нулирана. Влез отново.“, the email prefilled, the password empty and focused; typing the password logs in (3 `twofa@qa.local` logins in this test, the limit is 5 per minute).
## Ratings and comments (Day 5, Stage 4b)

- `tests/feedback.spec.ts` (Day 5 Stage 4b, ratings and comments; 29 tests). **Every test creates its own approved tool** (`createApprovedTool` in `support/pages.ts`: `frontend` creates it, the owner approves it through the API) and deletes it in `afterEach`; it never rates or comments on a seeded tool. Covers: the rating line on cards and the dashboard (text + `sr-only` sentence); rate, change with the arrow keys, the plural, remove; the author's view (no widget); a pending tool has no section and sends no request to `/comments` (author and owner); comment form (counter, line breaks, whitespace-only refused, a `<script>`/`<img onerror>` comment shown as text and nothing runs); „Покажи още“ with 21 comments; 375 px overflow; inline edit (focus, „(редактиран)“, Esc/„Отказ“, unchanged text sends nothing, one edit at a time); delete dialog (focus on „Отказ“, focus to the heading afterwards); the owner moderating (audit row with the tool name and ids, never the text); a comment without an author („Изтрит потребител“, response mocked); 429/422/404/500 answers mocked with `page.route` and declared with `allowErrors`; drafts, an open edit and an open dialog gone after goBack/goForward; a tool that goes back to review while its page is hidden shows no section and asks for no comments. **Creating comments is limited to 10 a minute per user**: the groups use different viewers (qa, pm, designer, backend, owner, frontend), and `ApiClient.addComment` waits out one `Retry-After` instead of failing.
- `tests/a11y-overlays.spec.ts` also scans, on a prepared `frontend`-authored tool with a rating and two comments (owner session): the **feedback section**, the **open inline edit** and the **delete alertdialog**, light and dark.
- `tests/a11y.spec.ts` also scans the four admin pages (`PAGES` in `support/pages.ts`) and the **queue with the reject dialog open**, each in light and dark.
- `tests/two-factor-policy.spec.ts` (project `policy`, last) also saves the 2FA policy through `/admin/settings` and checks the audit row. Saving a policy of `all` is deliberately not in the main project.

## Screenshots (not part of `npm test`)

```powershell
npm run screenshots     # 52 PNG in e2e/screenshots/ (gitignored)
```

12 pages × 375 / 1280 px × light / dark, named `{page}-{width}-{theme}.png`, plus `tool-feedback-{width}-{theme}.png` (the ratings and comments section on its own, Day 5 Stage 4b).

## Manual checklist (not automatable)

1. **Keyboard only** (do not touch the mouse): `/login` → Tab to Имейл, Парола, Вход, Enter. The skip link „Към съдържанието“ is the first Tab stop and moves focus to the content. Nav → „Инструменти“ → „Добави инструмент“ → fill the form, tick a category with Space, open „Нова категория“, Escape (focus returns to the button), submit with Enter. On the list: type in the search, change „Категория“ with the arrow keys, „Изчисти филтрите“, open a tile with Enter. „Изтрий“ → focus starts on „Отказ“; Escape returns focus to „Изтрий“; again → Tab to „Изтрий“ → Enter → toast and `/tools`. Throughout: the focus outline is always visible, focus never falls back to the page start, nothing traps you outside dialogs.
2. **`prefers-reduced-motion`**: DevTools → Rendering → Emulate CSS `prefers-reduced-motion: reduce` (or Windows: Accessibility → Visual effects → Animation effects off). User menu, mobile sheet, delete dialog, toasts appear without transitions.
3. **Zoom 200 %** (Ctrl + +, 1280 px window): dashboard, list, detail, form, users. No lost or overlapping content, no horizontal scroll, the mobile nav takes over.