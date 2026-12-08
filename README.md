# AI Tools Platform

An internal platform where teams share the AI tools they use: add a tool, put it in categories, say which roles it suits, and let colleagues discover, rate and discuss it. New tools from team members wait for the owner's approval before they appear in the catalogue.

The UI is in Bulgarian; code, comments and documentation are in English. Where this document names a UI element it gives the Bulgarian label with a short English gloss, e.g. „Администрация“ (Admin).

**Main features**

- Catalogue of approved tools with search and filters (role, category, tag), tiles with the average rating.
- Role-based recommendations: every tool says which roles it suits (owner, backend, frontend, pm, qa, designer); the dashboard („Табло“) shows the ones for your role.
- Approval workflow: a tool added by a team member is **pending** until the owner approves or rejects it (with a reason).
- Ratings (1–5 stars) and plain-text comments on approved tools, with owner moderation.
- Security: cookie-session login, TOTP two-factor authentication, password confirmation for sensitive actions, an append-only audit log.
- Admin area for the owner: approval queue, all tools, audit log, settings (two-factor policy), team list with „Нулирай 2FA“ (Reset 2FA).
- Light, dark and system theme; keyboard and screen-reader friendly (axe scans in the test suite).

## Tech stack

| Part | Technology |
|---|---|
| Containers | Docker Compose (Docker Desktop; on Windows with the WSL 2 backend) |
| Frontend | Next.js 16.4 (App Router) · React 19.3 · TypeScript · Tailwind CSS 4.3 · shadcn/ui primitives · IBM Plex Sans, `node:24-alpine` image |
| Backend | Laravel 13.45 · PHP 8.4 (`php:8.4-fpm-alpine`) · Laravel Sanctum (SPA cookie auth) · Laravel Fortify (headless, TOTP 2FA) |
| Web server | Nginx (`nginx:stable-alpine`) in front of PHP-FPM |
| Database / cache | MySQL 8.4 · Redis 8 (`redis:8-alpine`) |
| Tests | PHPUnit 12 feature tests (SQLite locally, MySQL in CI) · Playwright 1.65 + axe-core for the browser tests |

## Architecture

```mermaid
flowchart LR
    B[Browser]
    subgraph Docker Compose
        F["frontend<br/>Next.js dev server<br/>:3000"]
        N["nginx<br/>:80"]
        P["backend<br/>PHP-FPM / Laravel<br/>:9000"]
        M[("mysql<br/>:3306")]
        R[("redis<br/>:6379")]
    end
    B -- "http://localhost:8200<br/>pages" --> F
    B -- "http://localhost:8201<br/>API + cookies (CORS, CSRF)" --> N
    N -- FastCGI --> P
    P --> M
    P -- "cache (DB 1)" --> R
```

- The browser loads pages from Next.js and then calls the Laravel API **directly** (a different origin, so CORS and `credentials: "include"` are involved). Next.js does not proxy the API.
- Login is a Sanctum **SPA cookie session** (HttpOnly cookie, nothing in `localStorage`), with a CSRF token in the `X-XSRF-TOKEN` header. Details and the 2FA flow: [`docs/architecture/auth.md`](docs/architecture/auth.md).
- The frontend's route guards are only UX; **the backend is the security boundary**.

| Service | Published on the host | Inside the Docker network |
|---|---|---|
| `frontend` (Next.js) | http://localhost:8200 | `frontend:3000` |
| `nginx` (Laravel API) | http://localhost:8201 | `nginx:80` |
| `backend` (PHP-FPM) | not published | `backend:9000` |
| `mysql` | `localhost:3307` | `mysql:3306` |
| `redis` | not published | `redis:6379` |

The published ports are bound to `127.0.0.1` only: the app and the database are reachable from this computer, **not from other devices** on your network (the example database passwords are public, so MySQL must not be open to the LAN). `docker compose ps` shows them as `127.0.0.1:8200->3000/tcp` and so on.

## Reviewer quick start

This section takes you from a fresh clone to a logged-in session. You need nothing else.

### Prerequisites

- **Git**.
- **Docker Desktop** (a recent version with Docker Compose v2; tested with Docker 29). On Windows use the **WSL 2 backend** (Docker Desktop → Settings → General → "Use the WSL 2 based engine").
- **Free ports 8200, 8201 and 3307** on `127.0.0.1`. 8200 and 8201 are effectively fixed (they are also used by the CORS and Sanctum settings and by the e2e tests); 3307 can be changed with `MYSQL_HOST_PORT` in `.env`.
- A few GB of free disk space for the images and dependencies.
- **Nothing else on the host.** You do **not** need PHP, Composer, Node or MySQL: everything runs in containers. (Only the optional Playwright e2e tests need Node 24 on the host, see [Testing](#testing-and-ci).)

### Steps

Run everything from the project root. PowerShell on Windows and bash (macOS, Linux, Git Bash, WSL) are both shown.

**1. Clone**

```powershell
# PowerShell
git clone https://github.com/IvanBoychev/ai-tools-platform.git
cd ai-tools-platform
```

```bash
# bash
git clone https://github.com/IvanBoychev/ai-tools-platform.git
cd ai-tools-platform
```

**2. Create the two env files** (they are not in the repository)

```powershell
# PowerShell
Copy-Item .env.example .env
Copy-Item backend/.env.example backend/.env
```

```bash
# bash
cp .env.example .env
cp backend/.env.example backend/.env
```

- `.env` (root, read by Docker Compose): contains the ports and the database credentials. `DB_PASSWORD=change_me` and `DB_ROOT_PASSWORD=change_me_root` work as they are for a throwaway local run. **If you want other values, set them now, before the first `docker compose up`.** MySQL applies `DB_USERNAME` / `DB_PASSWORD` only on the first start with an empty volume; if you change them later, the backend fails with `SQLSTATE[HY000] [1045] Access denied` (fix: see [First-run troubleshooting](#first-run-troubleshooting); it deletes the data). Do not use a `$` character in a value.
- `backend/.env` (Laravel): needs **no edits**. It already points at the Docker services (`DB_HOST=mysql`, `REDIS_HOST=redis`). `APP_KEY` is empty on purpose; step 5 fills it. The database user and password are *not* set here, Compose passes them from the root `.env`.
- The frontend has no env file; Compose sets its API URL.

**3. Build and start**

```powershell
docker compose up -d --build
```

The same command works in bash. The **first start takes roughly 5–10 minutes** (an approximate estimate, not a measured time; it depends on your connection and machine): Docker downloads the images, builds the PHP image, and the `backend` and `frontend` containers install their dependencies (`composer install`, `npm install`) the first time they start. Later starts take seconds.

**4. Wait until it is ready**

```powershell
docker compose ps
docker compose logs -f backend      # Ctrl+C to leave
docker compose logs -f frontend
```

Ready means:

- `mysql` and `redis` show `(healthy)` in `docker compose ps` (the other containers have no health check; they show `Up`);
- the backend log ends with `NOTICE: ready to handle connections` (PHP-FPM; before that it prints `vendor/ is empty - running composer install...`);
- the frontend log shows `✓ Ready in …ms` (before that it runs `npm install`).

**5. Generate the app key**

```powershell
docker compose exec backend php artisan key:generate
```

This writes `APP_KEY` into `backend/.env`. Run it once; running it again logs everyone out.

**6. Create the tables and the demo data**

```powershell
docker compose exec backend php artisan migrate --seed
```

This creates the database tables, the test users (below), six categories, 13 example tools (8 approved, 3 pending, 2 rejected) and a few ratings and comments. Running the seeders again is safe: they update what exists and do not duplicate it.

**7. Open the app**

Open **http://localhost:8200**. You land on the login page. "Ready" looks like this: the login form with „Вход“ (Log in) enabled a moment after the page loads.

Log in as one of the [test users](#test-users). The owner is asked for a code from an authenticator app; see below how to set it up.

#### Running a second copy on the same machine

`docker-compose.yml` pins the project name (`name: ai-tools-platform`). Docker names the volumes (database, `vendor`, `node_modules`) after the **project name, not the folder**. So a second clone in another folder uses the **same volumes** as your first copy: both would share one database, and `docker compose down -v` in either of them deletes the data of both.

To run a second, independent copy, give it its own project name **before any `docker compose` command** in that window:

```powershell
# PowerShell
$env:COMPOSE_PROJECT_NAME = "ai-tools-copy"
```

```bash
# bash
export COMPOSE_PROJECT_NAME=ai-tools-copy
```

- The variable lives only in that terminal. In PowerShell it stays set until you close the window, so **close it, or run `Remove-Item Env:COMPOSE_PROJECT_NAME`, before you work in the original folder**; otherwise the original folder's commands act on the copy's project. In bash use `unset COMPOSE_PROJECT_NAME`.
- Check which project a window is using: `docker compose ls`, or `docker volume ls` (volume names start with the project name).
- The copy needs different host ports too (8200, 8201 are fixed, see Prerequisites), so stop the other copy first (`docker compose stop` in its folder) rather than running both at once.

### Test users

All accounts share the password `password`.

| Name | Role | Email | Notes |
|---|---|---|---|
| Иван Иванов | owner | `ivan@admin.local` | Has 2FA. Needs a code from the dev key below. |
| Елена Петрова | frontend | `elena@frontend.local` | |
| Петър Георгиев | backend | `petar@backend.local` | |
| Мария Димитрова | pm | `maria@pm.local` | |
| Георги Николов | qa | `georgi@qa.local` | |
| Николета Стоянова | designer | `nikoleta@designer.local` | |
| Тодор Тестов | qa | `twofa@qa.local` | Used by the 2FA tests; handy to try turning 2FA on. |

**The owner's two-factor key** is `AITOOLSDEVOWNER2`. To get codes:

1. In an authenticator app on your phone (Google Authenticator, Microsoft Authenticator, Aegis, 1Password, …) choose "Add account" → **"Enter a setup key"** (manual entry).
2. Account: anything (e.g. `AI tools owner`). Key: `AITOOLSDEVOWNER2`. Type: **time-based**. Defaults are right (6 digits, 30 seconds, SHA-1).
3. Log in as `ivan@admin.local`, enter the 6-digit code when asked. A code is accepted once; if you get "invalid code" right after a successful login, wait for the next code.

Or as a link for apps that import it: `otpauth://totp/AI%20tools:ivan@admin.local?secret=AITOOLSDEVOWNER2&issuer=AI%20tools`.

> **These passwords and the owner's TOTP key are public.** They are for local development only. The seeders refuse to run outside the `local` and `testing` environments, and these credentials must never be reused anywhere else (not for a real account, not on a server).

### What to try (a 5-minute tour)

1. **Log in as a member**, e.g. `elena@frontend.local`. The dashboard „Табло“ shows tools recommended for your role.
2. Open „Инструменти“ (Tools) → **„Добави инструмент“ (Add tool)**, fill the form (see [Adding a tool](#adding-a-tool-and-the-approval-workflow)) and save. The tool is **pending**: you see it under „Профил“ (Profile, in the user menu) with a pending tag, but it is **not in the catalogue**.
3. Log out and log in as the **owner** (`ivan@admin.local` + code). The nav has „Администрация“ (Admin) with a badge: open it. The queue „Чакащи“ (Pending) holds your tool and the three pending example tools; click **„Одобри“ (Approve)** on yours.
4. The tool is now in the catalogue. Log in as another user (use a second browser or a private window, see [Troubleshooting](#troubleshooting)), open the tool, give it **stars** and write a **comment**. You cannot rate your own tool.
5. As the owner, open the tool and **„Изтрий“ (Delete)** that comment (moderation), then open „Администрация“ → **„Одит лог“ (Audit log)**: the deletion is there (ids only, never the comment text).
6. Optional: „Настройки“ (Settings) → set the two-factor policy to everyone, log in as a member: you are sent to set up 2FA. Set it back to the owner only afterwards.

### Stop, restart, reset

```powershell
docker compose stop            # stop, keep everything
docker compose up -d           # start again (fast)
docker compose down            # remove containers, KEEP the database and installed dependencies
```

**Full reset** (a clean slate):

```powershell
docker compose down -v         # also deletes the volumes
docker compose up -d --build
docker compose exec backend php artisan key:generate   # only if backend/.env has no APP_KEY
docker compose exec backend php artisan migrate --seed
```

> **`down -v` deletes the volumes of the project *name*, not of the folder.** The name is pinned to `ai-tools-platform` in `docker-compose.yml`, so running it in any clone deletes the data of every copy that uses that name (see [Running a second copy](#running-a-second-copy-on-the-same-machine)). It deletes all data: the MySQL database (users, tools, ratings, audit log) and the installed `vendor/` and `node_modules` volumes. Uploaded screenshots live in `backend/storage/app/public/` on your disk and are not removed by it. To reset only the data and keep the dependencies: `docker compose exec backend php artisan migrate:fresh --seed` (local only).

### First-run troubleshooting

| Problem | What to do |
|---|---|
| `port is already allocated` / `bind: address already in use` | Another program uses 8200, 8201 or 3307. Find it: `Get-NetTCPConnection -LocalPort 8200 -State Listen` (PowerShell) or `lsof -i :8200` (bash), then stop it. For 3307 you can instead set `MYSQL_HOST_PORT` in `.env`. 8200 and 8201 must be free. |
| `Could not open input file: artisan`, `vendor/autoload.php` missing, or `composer install` still running | The backend is still installing dependencies on its first start. Wait for `ready to handle connections` in `docker compose logs backend`, then repeat the step. |
| Page does not load on http://localhost:8200 | The frontend is still running `npm install` / starting: wait for `✓ Ready` in `docker compose logs frontend`. |
| A container is not healthy / keeps restarting | `docker compose ps`, then `docker compose logs mysql` (first start takes up to ~30 s). If you changed `DB_PASSWORD` after the first start, see the next row. |
| `SQLSTATE[HY000] [1045] Access denied for user` | MySQL sets `DB_USERNAME` / `DB_PASSWORD` only on the first start with an empty volume. The root `.env` now differs from what MySQL was created with. Easiest fix: put the old values back in `.env` and `docker compose up -d`. If the copy has no data you need: `docker compose down -v`, then `docker compose up -d --build` and the migrate step. **`down -v` deletes the data of every copy that shares the project name** (see [Running a second copy](#running-a-second-copy-on-the-same-machine)). Next time set the passwords before the first `up`. |
| A second clone shows the first copy's data, or `down -v` in one wiped the other | Both use the pinned project name `ai-tools-platform`, so they share volumes. Use `COMPOSE_PROJECT_NAME` for the second copy: [Running a second copy](#running-a-second-copy-on-the-same-machine). |
| The owner's code is rejected | See [Troubleshooting](#troubleshooting): TOTP depends on the clock. Also check the key has no typo and the app entry is *time-based*. |
| Opening http://localhost:8201/api/tools in a browser tab gives `401` | Expected: the API only accepts a logged-in session from the app (the request needs an `Origin` header). Log in on http://localhost:8200 instead; to call the API by hand use DevTools, see [Troubleshooting](#troubleshooting). |
| Everything is broken after a long sleep or Docker update | `docker compose down` then `docker compose up -d` (data is kept). |

## Adding a tool and the approval workflow

**In the UI** (any logged-in user): „Инструменти“ → **„Добави инструмент“**. Fields:

| Field (BG) | Meaning | Rules |
|---|---|---|
| Име (Name) | the tool's name | required, up to 120 characters, unique (case-insensitive) |
| Линк (Link) | the tool's website | required, `http` or `https` |
| Линк към документация | documentation link | optional, `http` or `https` |
| Описание (Description) | one or two sentences | required, up to 1000 characters |
| Как се използва (Usage) | how to use it | required, **Markdown**, up to 20 000 characters |
| Реални примери (Examples) | real examples | optional, Markdown (no raw HTML, no images) |
| Категории (Categories) | at least one; „Нова категория“ creates a new one on the spot | required |
| Препоръчани роли (Recommended roles) | which roles the tool suits | at least one |
| Тагове (Tags) | free-form labels | optional, up to 10 |
| Снимки (Screenshots) | image uploads | optional, up to 5 files, 5 MB each, jpg / png / webp (no SVG) |

**Approval workflow**

| Who adds or edits | Result |
|---|---|
| a team member adds a tool | status **pending** (`Чака одобрение`) |
| the owner adds a tool | status **approved** immediately |
| the owner approves a pending tool | **approved**, visible in the catalogue |
| the owner rejects it | **rejected** with a required reason (up to 500 characters); the author sees the reason and can edit the tool, which sends it for a new review |
| a non-owner changes an approved tool (a real change, not an untouched save) | back to **pending** |

Where a tool is visible:

| Status | Catalogue | Tool page and „Профил“ | „Администрация“ |
|---|---|---|---|
| approved | everyone | everyone | owner |
| pending / rejected | **nobody** (not even the owner) | the author and the owner only | owner (queue and „Всички инструменти“) |

Anyone else who opens a hidden tool by its address gets the same 404 as for a tool that does not exist.

**Main API endpoints** (all under `http://localhost:8201`, JSON, session cookie, [details of every route](backend/routes/api.php)):

| Method and path | Purpose |
|---|---|
| `GET /api/user` | the current user and their role |
| `GET /api/tools` (`?search=`, `?role=`, `?category=`, `?tag=`, `?mine=1`, `?page=`) | approved tools; `mine=1` = your own tools in any status |
| `POST /api/tools` | add a tool (multipart: fields + `images[]`) |
| `GET /api/tools/{id}` | one tool (the 404 rule above applies) |
| `POST /api/tools/{id}` with `_method=PUT` | edit (PHP does not parse multipart on a real `PUT`) |
| `DELETE /api/tools/{id}` | delete (author or owner) |
| `GET /api/categories`, `POST /api/categories`, `GET /api/tags`, `GET /api/roles` | helpers for the form and filters |
| `/api/tools/{id}/rating`, `/api/tools/{id}/comments`, `/api/comments/{id}` | ratings and comments (below) |
| `/api/admin/*` | owner only: queue, approve / reject, stats, audit log, settings, 2FA reset |

Writes need the CSRF header; calling the API by hand is easiest from the browser's DevTools on http://localhost:8200 (see [Troubleshooting](#troubleshooting)).

## Ratings and comments

On the page of an **approved** tool, section „Оценки и коментари“ (Ratings and comments):

- **Rating:** 1–5 stars, one per user and tool, changeable („Премахни оценката“ removes it). Saved on selection. **You cannot rate your own tool** (the owner can rate other people's tools, not their own).
- **Comments:** plain text, 1–1000 characters, newest first, 20 per page („Покажи още“ = Show more). Everyone who can see the tool may comment, its author too. You can edit and delete your own comments; **only the owner can delete other people's** (moderation), and that is written to the audit log (ids only, never the text). Nobody, not even the owner, can edit someone else's comment.
- Comments are shown as text; HTML or Markdown in a comment is never interpreted.
- Limits per user: 10 new comments, 30 edits and 30 rating changes per minute.
- A pending or rejected tool has no such section. If an approved tool goes back to review, its ratings are kept but hidden.

## Roles and permissions

There are six roles, one per user: **owner**, **backend**, **frontend**, **pm**, **qa**, **designer**. Only the **owner** has extra rights. The other five have **identical permissions**; the role decides which tools are recommended to them (the „Препоръчани роли“ field and the role filter), not what they may do.

The matrix is derived from the policies (`ToolPolicy`, `ToolCommentPolicy`, `UserPolicy`), the route middleware in [`backend/routes/api.php`](backend/routes/api.php) and the Fortify overrides.

| Action | Owner | Member (backend, frontend, pm, qa, designer) |
|---|---|---|
| Log in; see the dashboard and the catalogue of **approved** tools | ✓ | ✓ |
| Open a pending / rejected tool | ✓ any | own tools only |
| Add a tool | ✓ (approved at once) | ✓ (starts **pending**) |
| Create a category | ✓ | ✓ |
| Edit or delete a tool | ✓ any | own tools only |
| Approve or reject a tool | ✓ | ✗ |
| See the approval queue, all tools, stats, audit log (`/admin`) | ✓ | ✗ |
| Rate a tool | ✓ (not own) | ✓ (not own) |
| Comment on an approved tool | ✓ | ✓ |
| Edit a comment | own only | own only |
| Delete a comment | any (audited) | own only |
| See the team list (`/users`) | ✓ | ✗ |
| Reset another user's 2FA (needs password confirmation; never one's own) | ✓ | ✗ |
| Change the two-factor policy (needs password confirmation) | ✓ | ✗ |
| Turn on your own 2FA | ✓ (required) | ✓ |
| Turn off your own 2FA | ✗ (the owner always needs it) | ✓, unless the policy requires it for everyone |

"Own" means the tool's creator or the comment's author. A tool whose creator account was removed can only be changed by the owner.

## Security

- **Two-factor authentication (TOTP)** via an authenticator app, with 8 single-use recovery codes. A policy chooses who must have it: `owner` (default) or `all`. The owner always needs it; a user who must have 2FA and has none can only reach the setup page until they set it up. Details: [`docs/architecture/auth.md`](docs/architecture/auth.md).
- **Lost phone:** the owner resets another user's 2FA from `/users` („Нулирай 2FA“). If the **only owner** is locked out, someone with shell access runs, from the project root: `docker compose exec backend php artisan user:reset-two-factor <email>`.
- **Password confirmation** (valid for 15 minutes) is required for 2FA setup, changing the policy and resetting someone's 2FA.
- **Audit log:** an append-only record of logins and failures, tool changes, approvals and rejections, 2FA events, settings changes and comment moderation. It stores field names, statuses and ids, never values or secrets. Visible to the owner under „Администрация“ → „Одит лог“.
- **Visibility:** a tool the caller may not see is a 404 (indistinguishable from a missing one), also for its ratings and comments.
- **Rate limits** (per user unless noted; answers `429` with `Retry-After`):

  | What | Limit |
  |---|---|
  | login | 5 per minute per email + IP |
  | 2FA code | 5 per minute per user being challenged |
  | wrong password confirmation | 5 per minute |
  | new comments / comment edits / rating changes | 10 / 30 / 30 per minute |
  | admin API | 120 per minute |

- **Caching:** Redis keeps the category counts, the status counts and the 2FA policy (database 1, one hour at most); every write path clears them.
- **Content:** Markdown is rendered without raw HTML and without images; comments are plain text; uploads are checked (type, size, no SVG).

Reporting a vulnerability: [`SECURITY.md`](SECURITY.md). Running this outside a developer machine: [`docs/production.md`](docs/production.md).

## Testing and CI

**Backend** (runs in the container, on SQLite, takes 1–2 minutes; about 1015 tests):

```powershell
docker compose exec backend php artisan test
docker compose exec backend vendor/bin/pint --test      # code style
```

**Frontend checks:**

```powershell
docker compose exec frontend npm run lint
docker compose exec frontend npm run typecheck
```

**End-to-end (Playwright)** runs on the **host**, not in Docker: the browser must open `http://localhost:8200`. This is the only thing that needs Node on the host (Node 24). The stack must be up and seeded.

```powershell
cd e2e
npm ci                              # first time
npx playwright install chromium     # first time
npx playwright test                 # about 7 minutes, ~150 tests
```

- **Wait about a minute between two full runs.** Login is limited to 5 attempts per minute per account, and the owner logs in several times per run. Details: [`e2e/README.md`](e2e/README.md).
- The tests create their own `E2E smoke …` data and delete it again. They need the seeded accounts, so run them against a local stack only.
- The project `policy` runs last on purpose (it switches the two-factor policy to "everyone" for a moment).

**CI** (GitHub Actions, [`.github/workflows/ci.yml`](.github/workflows/ci.yml)) runs on every pull request and on pushes to `main`:

| Job | What it does | Required check on `main`? |
|---|---|---|
| `backend` | PHP 8.4, MySQL 8.4 and Redis 8 services, `pint --test`, `php artisan test` | yes |
| `frontend` | Node 24: `npm ci`, lint, typecheck, `next build` | yes |
| `e2e` | the Docker stack on the runner, migrate + seed, the full Playwright suite (150 tests, about 10 minutes); report and traces are uploaded when it fails | **no** (not yet) |

`main` is protected by a ruleset: a pull request and the two green required checks are required, merges are merge commits. `e2e` is informational for now; the criterion for making it required is in [`docs/decisions.md`](docs/decisions.md) (Day 5, Stage 6). It is still worth running locally before a merge.

## Project structure

```
backend/        Laravel API: app/ (Models, Policies, Http, Services), routes/api.php, database/ (migrations, seeders), tests/
frontend/       Next.js app: app/ (pages and their components), components/ui/ (base components), lib/ (API client, helpers)
e2e/            Playwright tests (run on the host), screenshots script
docker/         Dockerfile and entrypoint for PHP, Nginx config
docs/           specs per day, decisions, architecture, setup notes, AI documentation, prompts, production notes
.github/        CI workflow, Dependabot, pull request template
.claude/        project subagents (security-reviewer, test-runner)
docker-compose.yml   the five services and their volumes
.env.example         Docker Compose variables (copy to .env)
CLAUDE.md            rules and context for the AI coding agent (also a good project overview)
```

## Troubleshooting

- **The API answers 401 when I open it in a tab, or I want to call it by hand.** Sanctum treats a request as part of the SPA session only if it comes from the app's origin. Open http://localhost:8200, log in, then in DevTools → Console:
  ```js
  fetch("http://localhost:8201/api/user", { credentials: "include" }).then(r => r.json()).then(console.log)
  ```
  Without `credentials: "include"` (and the right origin) the cookie is not sent. Writes also need the `X-XSRF-TOKEN` header (copy the URL-decoded `XSRF-TOKEN` cookie value).
- **A valid TOTP code is rejected.** TOTP depends on the clock. Compare `docker compose exec backend date -u` with your host's UTC time; after a laptop sleep WSL 2 can drift by minutes. Fix: `wsl --shutdown`, then restart Docker Desktop. Also, a code works once: after a successful login wait for the next code before using it again. If the owner is locked out completely, use the break-glass command in [Security](#security).
- **`429 Too Many Requests` on login.** The login limit is 5 attempts per minute per email and IP (the Bulgarian message says how many seconds to wait). Wait a minute. The same limit applies to wrong 2FA codes.
- **Two clones on one machine share data, or `COMPOSE_PROJECT_NAME` seems to act on the wrong copy.** The project name is pinned in `docker-compose.yml`; volumes follow the name, not the folder. See [Running a second copy](#running-a-second-copy-on-the-same-machine). A `$env:COMPOSE_PROJECT_NAME` set in PowerShell lasts until the window is closed: close it or `Remove-Item Env:COMPOSE_PROJECT_NAME`. Check with `docker compose ls`.
- **`SQLSTATE[HY000] [1045] Access denied`.** The database password in the root `.env` changed after MySQL's first start. See [First-run troubleshooting](#first-run-troubleshooting).
- **Two users at once.** A browser keeps one session per site. Use a normal window for one user and a private (Incognito) window, or another browser, for the second. Logging in as someone else in the same profile replaces the first session.
- **Cached values look stale.** The cache is Redis database **1** (the default connection, database 0, is not used for the cache). List keys: `docker compose exec redis redis-cli -n 1 --scan` (keys start with `laravel-database-laravel-cache-`). Clear it: `docker compose exec backend php artisan cache:clear`.
- **HTTP 500 or "permission denied" for `storage/` or `bootstrap/cache`.** Files created as root inside the container are not writable by PHP-FPM. `docker compose restart backend` re-applies the ownership.
- **The app does not open from a phone or another computer (`http://<your-ip>:8200`).** By design: the ports are bound to `127.0.0.1`, and the app would not work from another address anyway (CORS, Sanctum and the API URL are fixed to `localhost`). Use the same computer. Do not widen the binding to `0.0.0.0` while the example passwords are in use.
- **Windows: the project path has a space.** Always quote it in PowerShell. Keep LF line endings (`.gitattributes` handles it). More Windows and Docker notes: [`docs/setup/windows-and-docker.md`](docs/setup/windows-and-docker.md).
- **Uploads fail with a CORS or network error.** Nginx answers "413 body too large" itself, without CORS headers, so the browser shows a CORS error. Keep each file under 5 MB.

## Documentation index

| Where | What |
|---|---|
| [`docs/specs/`](docs/specs/) | one spec per day: [Day 1 auth and roles](docs/specs/day-1-auth-and-roles.md), [Day 2 AI tools](docs/specs/day-2-ai-tools.md), [Day 3 UI](docs/specs/day-3-ui.md), [Day 4 security](docs/specs/day-4-security.md), [Day 5 finalisation](docs/specs/day-5-finalization.md) |
| [`docs/decisions.md`](docs/decisions.md) | every design decision with its reasoning and the backlog |
| [`docs/architecture/auth.md`](docs/architecture/auth.md) | login, CSRF, 2FA flow, policy, break-glass |
| [`docs/carbon-audit.md`](docs/carbon-audit.md) | accessibility and design-system audit of the frontend |
| [`docs/ai-agents.md`](docs/ai-agents.md) | how the project was built with an AI coding agent |
| [`docs/prompts/`](docs/prompts/) | starter prompts for a development agent |
| [`docs/production.md`](docs/production.md) | what to change before running outside a developer machine |
| [`docs/setup/`](docs/setup/) | first-time setup notes, Windows and Docker, Laravel Boost |
| [`e2e/README.md`](e2e/README.md) | the browser tests in detail |
| [`SECURITY.md`](SECURITY.md) | how to report a vulnerability |
| [`CLAUDE.md`](CLAUDE.md) | the project rules and context for the AI agent |
