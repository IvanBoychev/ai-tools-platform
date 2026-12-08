# AI Tools Platform

Internal platform where teams share AI tools: add, categorize, recommend by role, discover. Roles: owner, backend, frontend, pm, qa, designer. Learning project (AI Vibecoding Academy), built day by day from scratch (no starter kit).

## Status
**Day 5 done, Stage 6 in backlog** finalisation (`docs/specs/day-5-finalization.md`); Stage 1 (`/` redirect, approved-only catalogue), Stage 2a (the two 500s: auth paths always answer JSON, the 2FA challenge after a reset ends with 409) and Stage 2b (Bulgarian 401/403/404/419/423 bodies, pending badge on every route change, `can.review`, tool URL in the queue, unique violations → 422) implemented. Stage 3a (Carbon audit, `docs/carbon-audit.md`) and Stage 3b (its fixes: 3b-1 the 7 must-fix items, focus ring + inset, light link/focus colours, underlined inline links, non-modal user menu, Bulgarian 404 page, `e2e/tests/a11y-overlays.spec.ts`; 3b-2 the should-fix items: sheet focus, top-right toasts with a close button, heading order, `--overlay` / `--shell-hover` tokens, Carbon letter-spacing; S3, S9, C1, C2 are in the backlog in `docs/decisions.md`) done; Stage 4a (ratings and comments, backend: `tool_ratings` / `tool_comments`, six routes, `{comment}` binding, `rating` on the tool resource, `comment.deleted_by_owner` audit, seeder) and Stage 4b (their frontend: rating line on cards, rating widget, comments with load more, inline edit, delete and owner moderation on the tool page, `ratings` limiter, `lib/feedback.ts`, e2e + axe, final Carbon check in `docs/carbon-audit.md` section 13) implemented; Stage 5 (cleanup, no behaviour change: one source for the DB credentials, dead code removed, informal „ти“ in backend messages, „г.“ kept with the date; details in `docs/decisions.md`) done; Stage 6 (e2e in CI: job `e2e`, not a required check, `docs/decisions.md`) done on branch `ci/e2e`; Stage 7 (documentation: `README.md` with the reviewer quick start, `docs/ai-agents.md`, `docs/prompts/`, `SECURITY.md`, `docs/production.md`) implemented. Next: Stage 8 (final review and walkthrough from a fresh clone) and Stage 9 (merge and tag).
**Day 4 done (merged and tagged):** security, 2FA, administration (`docs/specs/day-4-security.md`); Stage 0 (git rules, agents, CI) and Stage 1 (tool approval status, visibility, audit log) and Stage 2 (admin API under `/api/admin`, `role` middleware, Redis cache) and Stage 3a (2FA backend: TOTP, policy, `two-factor.required`, settings and 2FA reset endpoints, auth audit) and Stage 3b (2FA UI: login challenge step, `/profile/security`, global 403/423 handlers, e2e with TOTP) and Stage 4 (admin panel UI: `/admin` queue, all tools, audit log, settings; status tags and banners; „Нулирай 2FA“ on `/users`) implemented; the seeded owner logs in with a code from the fixed dev secret.
**Day 1 done:** environment, auth, roles, dashboard (`docs/specs/day-1-auth-and-roles.md`). **Day 2 done:** AI tools (`docs/specs/day-2-ai-tools.md`). **Day 3 done:** UI/UX (`docs/specs/day-3-ui.md`); Stage 0 (Playwright smoke tests in `e2e/`) and Stage 1 (tokens, theming, IBM Plex Sans, shadcn, base components in `frontend/components/ui/`) and Stage 2 (app shell: top bar, role-based nav from `frontend/lib/navigation.ts`, user menu with theme choice, mobile sheet, skip link) and Stage 3 (`GET /api/users` owner-only, `GET /api/tools?mine=1`, `/profile` and `/users` pages) and Stage 4a (dashboard, tools list tiles/filters/pagination, status views, login) and Stage 4b (tool detail, delete alertdialog, form, category dialog, toasts) and Stage 5 (axe a11y scans in light/dark, role-nav + theme e2e, console-error guard, screenshots project) implemented.
Update this file when the code changes. Long explanations go to `docs/`; this file keeps a one-liner + link.

## Stack
Laravel 13 / PHP 8.4 (FPM) + Nginx → `backend/` · Next.js 16 + React + TS (App Router), Node 24 → `frontend/` · MySQL 8.4 · Redis 8 · Sanctum SPA cookie auth + headless Fortify · Docker Compose on Windows (Docker Desktop, WSL 2).

## Structure
```
backend/                 Laravel (.claude/skills/ + boost.json = Laravel Boost)
frontend/lib/api.ts      fetch wrapper: credentials, CSRF, typed 401/422/429 errors, global 403 `two_factor_required` and 423 handlers (registered by components via `configureApiHandlers`)
frontend/lib/types.ts    shapes of the API JSON
frontend/lib/two-factor.ts  setup URL, `needsTwoFactorSetup`, `homeFor`, 429 text
frontend/lib/navigation.ts  nav items + role filter + active-link check + optional `badge` (desktop and mobile share it)
frontend/lib/admin.ts       Bulgarian audit labels, action groups, `auditDetails` (metadata whitelist), date formats
frontend/lib/pending-count.ts  pending-tools count store (nav badge, admin sub-nav)
frontend/lib/format.ts      `formatDate` / `formatDateTime` (bg-BG, no-break space before „г.“)
frontend/lib/feedback.ts    rating/relative-date formatting (`Intl`), pure functions; the UI is `frontend/app/tools/[id]/feedback/`
frontend/app/            auth-provider.tsx (useAuth), use-require-auth.ts, page.tsx (`/` redirect), not-found.tsx, ui/ (APP widgets: header, main-nav, user-menu, mobile-nav, nav-badge, pending-count-sync, theme-choice, clock, password-confirm, confirm-action, markdown), tools/ (list, filters, form/, new/, [id]/ with delete, review banner, edit/ and feedback/ = ratings + comments; `status-views.tsx` and `pagination.tsx` here are shared app-wide), login/ (login-form, two-factor-challenge), dashboard/, profile/ (+ security/), users/ (owner), admin/ (owner: queue, tools/, audit/, settings/; `review-actions.tsx` = approve/reject hook + dialog, `use-admin-data.ts`), globals.css (ALL design tokens)
frontend/components/     theme-provider.tsx (next-themes), ui/ (shadcn PRIMITIVES: Button, field, Tag/RoleTag, Tile, Dialog, AlertDialog, Sheet, DropdownMenu, Sonner)
backend/lang/            Bulgarian validation and auth texts (`bg/`)
docker/                  php/Dockerfile, php/entrypoint.sh, php/uploads.ini, nginx/default.conf
README.md, SECURITY.md   reviewer quick start, test users, permissions matrix (root); private vulnerability reporting
docs/                    setup/, specs/, architecture/, decisions.md, carbon-audit.md, ai-agents.md (how it was built with AI), prompts/ (starter prompts), production.md (what to change outside a dev machine)
e2e/                     Playwright smoke tests, run on the Windows host (see README.md there); axe scans, console-error guard (support/fixtures.ts), TOTP helper (support/totp.ts, `otplib`), `policy` project runs last, `npm run screenshots`
.github/                 workflows/ci.yml (jobs `backend`, `frontend` = required; `e2e` = informational), dependabot.yml, pull_request_template.md
.claude/agents/          security-reviewer (Opus, read-only), test-runner (Haiku)
.mcp.json                MCP servers (Laravel Boost via the backend container)
.env.example             Compose variables (copy to .env)
```

## Services and ports
| Service | Compose | Browser | In Docker network |
|---|---|---|---|
| Next.js | `frontend` | http://localhost:8200 | `frontend:3000` |
| Laravel (Nginx) | `nginx` | http://localhost:8201 | `nginx:80` |
| PHP-FPM | `backend` | — | `backend:9000` |
| MySQL | `mysql` | localhost:3307 | `mysql:3306` |
| Redis | `redis` | — | `redis:6379` |

Containers use service names, NOT `localhost` (`DB_HOST=mysql`, `REDIS_HOST=redis`). Next.js in the browser → `http://localhost:8201`.

## Commands
Run from the project root.
```bash
docker compose up -d | down | ps | logs -f backend
docker compose exec backend php artisan migrate
docker compose exec backend php artisan db:seed
docker compose exec backend php artisan migrate:fresh --seed   # resets the DB (local only!)
docker compose exec backend composer require <package>
docker compose exec frontend npm install <package>
docker compose exec frontend npm run lint
```
E2E (the only commands run on the **host**, PowerShell; the stack must be up and seeded):
```powershell
cd "D:\Web Dev\ai-tools-platform\e2e"; npm ci; npx playwright install chromium   # first time
npx playwright test                                                              # run
```

## Working rules
- **Never run `php`, `composer`, `npm`, `node` or `mysql` on the host**; always `docker compose exec`. **One exception: `e2e/` (Playwright) runs `npm`/`npx` on the host** (browser origin must be `localhost:8200`); the stack must be up.
- API JSON is **flat, not wrapped in `data`** (global `JsonResource::withoutWrapping()` in `AppServiceProvider`; `GET /api/user` → `{ id, name, email, role: { value, label } }`). Follow this for new resources. Paginated lists keep Laravel's `{ data, links, meta }`.
- Prefer free GitHub services (Actions, Dependabot, code scanning) over local runs when they fit; locally run only targeted tests for the change. The full e2e suite runs in CI.
- Never commit `.env` files; keep `.env.example` current. Never hardcode passwords, keys or tokens.
- Before changing `docker-compose.yml` or a Dockerfile, briefly explain why.
- Small steps; after each, give a verify command and the expected result.
- The developer is a junior who is learning: briefly explain what and why.
- **English** everywhere (chat, code, comments, docs, names, commits). **Exception: user-facing UI text is Bulgarian.**
- `cacheComponents: true` (`next.config.ts`): visited pages are hidden, not unmounted, so client state survives navigation. Reset transient state explicitly (see `form.reset()` in `login-form.tsx`).
- When unsure about a version or API, check the official docs instead of guessing.

## Git (from Day 4)
- Never commit or push to `main`; work on the day's branch (`feat/day-N-<topic>`, e.g. `feat/day-5-finalization`). `main` is protected: PR + green CI (`backend`, `frontend`), merge commit.
- Run `git status` and `git diff --stat` before every commit; never stage `.env*`, `e2e/.auth`, screenshots, `storage/`.
- No force push, no rewriting pushed commits, no blind `git add -A`.
- One commit per stage, Conventional Commits, push after each stage.
- After pushing a stage, tick that stage in the PR checklist with `gh pr edit` (edit the PR body; tick any earlier stage that is still unticked).

## Roles and test users
One role per user: `role` column cast to enum `App\Enums\Role`; not mass-assignable. Seeded by `UserSeeder` (idempotent, runs only in `local`/`testing`). Password for all: `password` (**local only**). The owner has a confirmed 2FA with the fixed dev secret `AITOOLSDEVOWNER2` (`UserSeeder::OWNER_TOTP_SECRET`, public like the passwords; add it to an authenticator app or compute codes with `otplib`); nobody else has 2FA at seed time.

| Name | Role | Email |
|---|---|---|
| Иван Иванов | owner | ivan@admin.local |
| Елена Петрова | frontend | elena@frontend.local |
| Петър Георгиев | backend | petar@backend.local |
| Мария Димитрова | pm | maria@pm.local |
| Георги Николов | qa | georgi@qa.local |
| Николета Стоянова | designer | nikoleta@designer.local |
| Тодор Тестов | qa | twofa@qa.local (for the 2FA flow tests) |

## Auth
Sanctum SPA cookie session (HttpOnly, nothing in localStorage) + headless Fortify (`POST /login`, `POST /logout`, TOTP 2FA routes since Day 4 Stage 3a); CSRF via `XSRF-TOKEN` cookie → `X-XSRF-TOKEN` header, 419 retried once. Frontend guards are UX only; the backend is the security boundary; no `proxy.ts` on purpose. Details and the 2FA flow, policy and break-glass command: `docs/architecture/auth.md`.

## Laravel Boost
MCP via `docker compose exec -T backend php artisan boost:mcp` (backend must be running). Run Boost commands only through the container. Don't edit inside `<laravel-boost-guidelines>` in `backend/CLAUDE.md`. If `boost:update` recreates `backend/.mcp.json`, delete it. Details: `docs/setup/laravel-boost.md`.

## Gotchas (Windows / Docker)
- Path has a space: always quote it. LF line endings only (`.gitattributes`).
- Keep `--webpack` + `WATCHPACK_POLLING` in the frontend compose command (Turbopack misses file changes on Windows mounts).
- Tailwind runs via PostCSS; keep `@tailwindcss/postcss` at exactly the `tailwindcss` version.
- DB credentials live only in the root `.env`; Compose passes `DB_USERNAME`/`DB_PASSWORD` to the backend container (a real env var wins over `backend/.env`, which must not set them). MySQL applies them only when its volume is first created: changing them later needs `ALTER USER` or a new volume. The ports 8200/8201 are effectively fixed (hardcoded in e2e, CORS/Sanctum env, tests and docs), not freely configurable.
- HTTP 500 / permission errors in `storage/` or `bootstrap/cache` → `docker compose restart backend`. Never run php-fpm as root.
- Upload limits must match in every layer: PHP `upload_max_filesize=5M`, `post_max_size=30M`, `max_file_uploads=10` (`docker/php/uploads.ini`) and Nginx `client_max_body_size 30m`; defaults break uploads confusingly.
- Nginx 413 (body too large) is answered by Nginx, not Laravel, so it has no CORS headers: the browser shows a CORS/network error, not a 413.
- Uploaded files are served by an Nginx `^~ /storage/` alias to `storage/app/public/`; do NOT use `storage:link` (symlinks on Windows bind mounts are unreliable).
- `Storage::fake('public')` is set globally in `tests/TestCase.php` (a test once deleted real uploads); never write tests that touch the real `public` disk.
- `curl.exe` on Windows mangles Cyrillic in arguments; test Cyrillic payloads from a file, a Pest test or the browser.
- Tests: JSON columns (`audit_logs.metadata`): never `assertSame` on decoded arrays with 2+ keys, MySQL reorders keys (SQLite does not, so only CI fails); use `assertEquals` / `assertEqualsCanonicalizing`.
- PowerShell: multi-line text for `gh` or `git` goes through a file, never an inline string (`gh pr edit --body-file <file>`, `git commit -F <file>`); an inline `--body "…"` lost all newlines in the PR description once. Write the file outside the repo (scratchpad) with LF endings, and verify with `gh pr view <n> --json body`.
- Details: `docs/setup/windows-and-docker.md`, one-time setup: `docs/setup/day-1-bootstrap.md`.

## Decisions (one line each; reasoning in `docs/decisions.md`)
- Custom Docker env, not the starter kit. Docker Desktop + WSL 2. Project stays in `D:\Web Dev\`.
- Next.js dev on webpack, not Turbopack (hot reload on Windows); Tailwind via PostCSS in dev and in `next build` (no Turbopack loader).
- Laravel Boost MCP via the backend container from the root `.mcp.json`; Boost Tailwind skill dropped.
- Auth: Sanctum SPA cookie + headless Fortify, no API tokens, no registration (accounts are seeded).
- CORS: one fixed `allowed_origins` (`FRONTEND_URL`), no regex; `max_age` 0.
- One role per user (enum column); a separate table only if multiple roles are ever needed.
- Tools (Day 2, `docs/specs/day-2-ai-tools.md`): roles stay the `Role` enum, tool ↔ role via table `tool_roles` (no `roles` table).
- Categories: many-to-many, ≥ 1 per tool, any user can create one inline. Tags: free-form, created on save by slug, optional, max 10.
- Authorization: `ToolPolicy` (update/delete = creator or `owner`) applied via route `->can()` middleware only (FormRequest `authorize()` returns `true`), no inline role checks; frontend only hides buttons using `can` from `ToolResource`.
- Multipart writes: create is `POST /api/tools`, update is `POST /api/tools/{tool}` with `_method=PUT` (PHP does not parse multipart on real PUT).
- Markdown (`usage`, `examples`) rendered by `react-markdown` without `rehype-raw`, images disabled (third-party tracking); screenshots only via upload (jpg/png/webp, no SVG, max 5 × 5 MB).
- UI in Bulgarian, code in English; greeting „Здравей, {name}!“ (gender-neutral).
- E2E (Day 3, `docs/decisions.md`): Playwright on the Windows host in `e2e/` (CORS/cookies need the `localhost:8200` origin); logs in once per role (`storageState`), tests create and delete their own `E2E smoke …` data.
- UI rules (Day 3): Carbon-style design system in `docs/specs/day-3-ui.md` ("Design system"). Components use **semantic tokens only** (`bg-layer`, `text-text-primary`, ...), no hex and no Tailwind palette colours outside `globals.css`; **at most one primary button per view**; square corners (tags are pills); theme System/Light/Dark via `next-themes` (`data-theme`). New shadcn components: after `shadcn add`, restyle to these rules and make sure `lib/utils.ts` still uses `clsx` + `tailwind-merge` (not the `cn` npm package).
- Users (Day 3 Stage 3): `GET /api/users` is owner-only (`UserPolicy::viewAny` via route `->can()`); the `/users` page always asks the API and shows the 403 view from its answer (no client role check). `GET /api/tools?mine=1` = own tools, validated `boolean` (only `1`/`0`), AND with the other filters.
- Product name (Day 3 Stage 4a): „AI инструменти“ everywhere in the UI (top bar, titles, login); the tools list h1 is „Инструменти“ (same as its nav item). Tool tiles have no image.
- E2E guard (Day 3 Stage 5): e2e tests import `test` from `e2e/support/fixtures.ts`; any console error or page error fails the test. Expected errors are declared per test with `allowErrors(...)` (status + URL), never globally; details in `docs/decisions.md`.
- Agents (Day 4, D12 in the spec): `security-reviewer` (read-only, Opus) after auth/admin stages and on the full PR; `test-runner` (Haiku) for test runs. Sequential only (one Docker stack, one DB); the main session fixes findings.
- Approval and visibility (Day 4 Stage 1, `docs/decisions.md`): `tools.status` = `ToolStatus` enum (DB default `pending`, never fillable). Non-owner create → `pending`, owner create → `approved`; only a **real change** by a non-owner sends a tool back to `pending` (an untouched save does nothing). Opening a tool by id goes through `Tool::visibleTo($user)` (owner sees all, others approved + own); `{tool}` is bound in `AppServiceProvider` (not in routes) so a hidden tool is the same 404 as a missing one. Since Day 5 the **catalogue is approved-only for everyone incl. the owner**: `GET /api/tools` = `Tool::approved()`, `?mine=1` = own tools in any status (Профил); category counts and `/api/tags` = approved tools only. `/` is a client redirect (guest → `/login`, user → `homeFor`), no landing page. `status`/`rejection_reason`/`reviewed_at` appear in resources for the author and the owner only (`ToolPolicy::viewReview`).
- Audit log (Day 4 Stage 1): `App\Services\AuditLogger` called inside the write transaction; table `audit_logs` is append-only at the Eloquent level only (`AuditLog` throws on update/delete; the query builder bypasses it). Log field names and statuses, never values or secrets. Accepted risks (hidden tool names are unique, screenshots of hidden tools reachable by their random URL) are in `docs/decisions.md`.
- Admin API and cache (Day 4 Stage 2, `docs/decisions.md`): `/api/admin/*` = `auth:sanctum` + `role:owner` (`EnsureUserHasRole`, runs before route binding so a non-owner gets 403 for every id) + policies per object. Redis keys `categories:with-counts` and `tools:status-counts` (`App\Support\CacheKeys`, plain arrays only, TTL 1 h) are forgotten by `CacheInvalidator` after commit inside every tool/category write; a new write path must call it. Seeders call it too.
- 2FA (Day 4 Stage 3a, `docs/decisions.md`, `docs/architecture/auth.md`): TOTP via Fortify with `confirm` + `confirmPassword`. Policy `two_factor_policy` (`owner` | `all`, table `settings`, cache `settings:two_factor_policy`; the owner role always needs 2FA). Middleware `two-factor.required` = every authenticated API route **except `GET /api/user`** (allowlist by placement, enforced by route-table tests; it is also in the middleware priority list before `SubstituteBindings`). A new authenticated API route must be inside that group. `UserFactory::withRole(Role::Owner)` gives the owner a confirmed 2FA (`withoutTwoFactor()` after it for lock-out tests). Fortify's enable/disable/confirm-password actions are replaced in `FortifyServiceProvider` (no disabling or `force`-swapping a required 2FA; 5 wrong passwords/min). Break-glass: `php artisan user:reset-two-factor {email}`.
- 2FA UI (Day 4 Stage 3b, `docs/decisions.md`, `docs/architecture/auth.md`): the frontend reacts to **status and `code`, never to message text** (the 423 body is English). 403 `two_factor_required` → `/profile/security?setup=1`; 423 → one shared password dialog (`ui/password-confirm.tsx`) then the request is retried once; both are registered through `configureApiHandlers`. `useRequireAuth` reports "loading" for a user who must set up 2FA, so pages fire no request the API would refuse. After a setup that was required, „Готово“ goes on to `/dashboard`. **Every route the browser calls needs CORS**: Fortify's routes are outside `api/*`, so `config/cors.php` lists `two-factor-challenge` and `user/*` (`CorsTest` walks the Fortify routes). Only the owner login in `e2e/tests/auth.setup.ts` may submit a valid owner TOTP code; other tests use `invalidTotp()`.
- Admin UI (Day 4 Stage 4, `docs/decisions.md`): approve/reject send the `updated_at` of the row on screen; **409** (edited meanwhile) → reload + notice, 422/404 also reload; the UI reacts to the status, never to message text. Admin pages have no client role guard (the API's 403 decides; the sub-nav is just hidden). The tool page shows review buttons by `can.review` from `ToolResource` (`ToolPolicy::review`; UX only, the admin API decides; backend tests pin the shape of `can`). Status colours are tokens (`--status-*`, ≥ 4.5:1, never blue); `StatusTag` = icon + API label. Audit „Детайли“ = whitelist formatter, never raw JSON. A password confirmation is shared by every test using `owner.json`: use `confirmPasswordIfAsked`.
- Always JSON (Day 5 Stage 2a, `docs/decisions.md`, `docs/architecture/auth.md`): `ForceJsonResponse` (first in the global stack) sets `Accept: application/json` on every path in `config/cors.php`, so Fortify and `password.confirm` never take their redirect branch (a 500 with `views => false`). **A path added to `cors.php` is forced to JSON too**; `AuthRoutesAnswerJsonTest` fails for a route in neither list.
- Challenge after a reset (Day 5 Stage 2a, `docs/decisions.md`): `App\Http\Requests\TwoFactorLoginRequest` (bound over Fortify's) ends a challenge whose user has no **confirmed** 2FA with `409 {code: "two_factor_reset"}` and drops `login.id`; the UI reacts to status + code and returns to the login form (email kept, password focused). Any new override of a Fortify request/action goes through a container binding in `FortifyServiceProvider`.
- Error bodies (Day 5 Stage 2b, `docs/decisions.md`): JSON 401, 403 (policy without a message), 404 (model binding), 419 and 423 answer in Bulgarian from `->render()` callbacks in `bootstrap/app.php` and `App\Http\Middleware\RequirePassword` (the `password.confirm` alias; bound in `AppServiceProvider` with `auth.password_timeout`). The 404 is one fixed text so a hidden tool and a missing id stay byte-identical. 405, Fortify's 404 and `Origin mismatch.` are still English (backlog). A policy's own `Response::deny('…')` text is kept.
- Unique violations (Day 5 Stage 2b): `App\Support\UniqueViolation` maps `categories`/`tools` name and slug → `name`, `tags` name/slug → `tags` to a normal 422 (not reported); any other unique violation stays a 500 on purpose. A new unique column that an endpoint can reach must be added to `UniqueViolation::FIELDS`.
- Header effects (Day 5 Stage 2b): `PendingCountSync` refreshes the nav badge on every route change (`usePathname()`), so it sits in `<Suspense fallback={null}>` like `MainNav`; anything in the header that reads the path needs Suspense (a dynamic route such as `/tools/[id]` logs a console error otherwise, which the e2e guard fails).
- Focus and links (Day 5 Stage 3b-1, `docs/carbon-audit.md` section 11): `focus-ring` draws `outline: 2px solid var(--focus)` (light #0e6fa3); filled buttons add the `focus-inset` utility (token `--focus-inset`: white / #161616), so a new filled variant needs it too. `<header>` re-points `--focus` to `--focus-on-shell` (white): anything inside the top bar gets a white ring for free, anything portalled out of it (user menu, sheet) keeps the normal one. Links inside a sentence are underlined at rest; standalone links underline on hover. `buttonVariants()` used outside `Button` must go through `cn()` (the base `border-transparent` otherwise beats the variant). The user menu is `modal={false}`; every overlay is scanned by axe in `e2e/tests/a11y-overlays.spec.ts` (add a new overlay there).
- Carbon audit (Day 5 Stage 3, `docs/carbon-audit.md`, `docs/decisions.md` "Stage 3b"): focus = `--focus` plus `--focus-inset` on filled buttons; links inside a sentence are underlined; new UI follows the report's "Carbon rules for new UI" (section 8): actions are buttons, navigation is links (so „Премахни оценката“ and „Покажи още“ are ghost buttons), the tool page keeps its single primary, toasts end with a period. Intentional deviations from Carbon (brand colours, Plex Sans on Tailwind/shadcn, role tags, 14 px field label, sheet navigation, ...) are listed in `docs/decisions.md` and are not findings.
- Tokens and toasts (Day 5 Stage 3b-2): every hover inside the top bar is `bg-shell-hover` (never `layer-hover/NN`); the scrim behind Dialog/AlertDialog/Sheet is `bg-overlay` (Carbon `$overlay` 0.6); no palette colour outside `globals.css`. Toasts sit top right under the bar with a close button (Sonner's own close-button rules are overridden in `globals.css`); an error toast that carries an instruction uses `duration: Infinity` and must stay closable by keyboard (Alt+T → Tab → Tab). `ToolCard` takes `headingLevel` (2 on a page whose h1 is directly above the tiles, 3 under a section h2); `checkHeadingOrder` runs on every page in `a11y.spec.ts`. Small type (`text-helper`, `text-body-compact`) carries Carbon's letter-spacing, so check 375 px wraps after changing copy.
- Ratings and comments (Day 5 Stage 4a, `docs/decisions.md` "Stage 4a"): `PUT|DELETE /api/tools/{tool}/rating`, `GET|POST /api/tools/{tool}/comments`, `PATCH|DELETE /api/comments/{comment}`, all in the `two-factor.required` group and **not** under `role:owner` (policies decide per object). `{comment}` is bound in `AppServiceProvider` **through a tool the caller can see** (a hidden tool's comment = the same fixed 404). Rate: not your own tool (403 with a Bulgarian message); a visible but non-approved tool → 422 `errors.tool` on rating writes and on list/create/edit of comments (DELETEs stay allowed). Only the author edits a comment (not the owner); the author or the owner deletes, and the owner deleting someone else's is audited (`comment.deleted_by_owner`, subject = the tool, ids only, never the text). Throttles: `comments` 10/min (create), `comment-edits` 30/min (PATCH), `ratings` 30/min (PUT and DELETE rating, one bucket), per user. `ToolListResource` carries `rating {average, count, mine}` (`Tool::withRatingSummary()` = one query per page; `null` for a non-approved tool). A rating or comment must never touch `tools.updated_at` (the review version). A user's removal keeps their ratings and comments (`nullOnDelete`). **Comments are plain text: the frontend renders them as text nodes, never `dangerouslySetInnerHTML` or Markdown.**
- Ratings and comments UI (Day 5 Stage 4b, `docs/decisions.md` "Stage 4b"): the section (`app/tools/[id]/feedback/`) exists only for approved tools (`isFeedbackOpen`: `rating !== null` and status absent or approved) and sends no request otherwise. The rating is five native radios drawn as stars, saved on selection with the newest value winning. Relative times render the absolute date on the server and during hydration (`useSyncExternalStore`, server snapshot `null`). Every piece of draft state (comment, edit, delete dialog, errors) is reset by a cleanup effect. Errors are inline and chosen by status; a 404 on an edit/delete removes the row with a notice. Creating comments is 10/min per user, so e2e groups use different viewers. Review changed shots with the Stage 3b diff; new e2e tests create their own approved tool (`createApprovedTool`).
- DB credentials (Day 5 Stage 5, `docs/decisions.md`): one source, the root `.env`; the backend container gets `DB_USERNAME`/`DB_PASSWORD` from Compose, `backend/.env` keeps only `DB_CONNECTION/HOST/PORT/DATABASE` (Docker defaults are in `backend/.env.example`). Local tests stay on SQLite because phpunit `<env>` does not override real env vars, so those four must not be exported by Compose.
- CI (Day 4): GitHub Actions `backend` (MySQL 8.4 + Redis 8, `php artisan test`, `pint --test`) and `frontend` (lint, typecheck, build); local tests stay on SQLite; `e2e` (Docker stack on the runner + the full Playwright suite, dev server, one run, no retries, failure-only artifact) is **not** a required check; it becomes one after 5 consecutive green runs on `main` (Day 5 Stage 6, `docs/decisions.md`).
