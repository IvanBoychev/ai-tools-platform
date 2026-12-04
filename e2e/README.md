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

## Maintenance notes

- Stage 4 of Day 3 changes the dashboard. The role-label assertion in `tests/auth.spec.ts` (`dashboard greets <role>`) must then move to the greeting block (h1 + role tag).
