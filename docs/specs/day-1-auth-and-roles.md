# Day 1, Stage 2: Auth, roles and dashboard

Goal: users log in from Next.js with seeded accounts, and the dashboard greets them and shows their role.
Day 1 acceptance criteria: working login for all roles; Next.js shows data from the Laravel backend.

Work through the parts in order. After each step, run its verification and wait for the developer's confirmation.
Before writing Laravel config, check the current Laravel 13 docs with the Boost `search-docs` tool (Sanctum SPA auth, Fortify, CORS). Before writing Next.js code, read the bundled docs (see `frontend/CLAUDE.md`).

## Decisions (agreed)
| Topic | Decision |
|---|---|
| Auth | Laravel Sanctum **SPA (cookie) authentication** + **Laravel Fortify** (headless, no views) for login/logout |
| Roles | One role per user: `role` string column + backed PHP enum `App\Enums\Role` |
| UI language | Bulgarian for all user-facing text. Code, comments and identifiers stay in English |
| Seed users | 6 users, one per role, Cyrillic names, password `password` (local only) |
| Registration | Disabled. This is an internal platform; accounts are created by seeding / later by an owner |

## Why cookie-based SPA auth
- The session lives in an HttpOnly cookie that JavaScript cannot read, so an XSS bug cannot steal it (unlike a token in localStorage).
- CSRF is handled by Sanctum's `XSRF-TOKEN` cookie + `X-XSRF-TOKEN` header.
- `localhost:8200` and `localhost:8201` are the same *site* (cookies ignore ports), so cookie auth works across the two dev ports.
- The backend is the security boundary. Frontend route guards are for UX only.

## Test users
| Name | Role | Email |
|---|---|---|
| Иван Иванов | owner | ivan@admin.local |
| Елена Петрова | frontend | elena@frontend.local |
| Петър Георгиев | backend | petar@backend.local |
| Мария Димитрова | pm | maria@pm.local |
| Георги Николов | qa | georgi@qa.local |
| Николета Стоянова | designer | nikoleta@designer.local |

All passwords: `password`.

---

## Part A: Backend (Laravel)

### A1. Role enum and column
- `app/Enums/Role.php`: backed string enum with cases `Owner='owner'`, `Backend='backend'`, `Frontend='frontend'`, `Pm='pm'`, `Qa='qa'`, `Designer='designer'`, and a `label()` method returning the display name (`Owner`, `Backend`, `Frontend`, `PM`, `QA`, `Designer`).
- Migration adding an indexed `role` string column to `users`.
- `User` model: cast `role` to `Role::class`. `role` must NOT be mass-assignable from request input.
- `UserFactory`: default role `Role::Frontend`.

Verify: `docker compose exec backend php artisan migrate` succeeds; the Boost `database-schema` tool shows `users.role`.

### A2. Seeder
- `database/seeders/UserSeeder.php` creating the 6 test users above, idempotent (`updateOrCreate` by email), called from `DatabaseSeeder`.
- Refuse to run in production (seed passwords are public).

Verify: `docker compose exec backend php artisan db:seed` twice in a row → still exactly 6 users (check with the Boost `database-query` tool).

### A3. Sanctum SPA setup
- Install Sanctum + API routes the Laravel 13 way (check docs; likely `php artisan install:api`).
- Enable stateful API auth for the SPA (check docs; likely `statefulApi()` in `bootstrap/app.php`).
- `backend/.env` (non-secret lines only):
  ```
  FRONTEND_URL=http://localhost:8200
  SANCTUM_STATEFUL_DOMAINS=localhost:8200
  ```
- Do not set `SESSION_DOMAIN` (leave the default `null`): a host-only cookie is already sent across ports on localhost.
- Add the same two keys (with these values) to `backend/.env.example`.
- CORS (publish `config/cors.php` if it doesn't exist): paths `api/*`, `sanctum/csrf-cookie`, `login`, `logout`; allowed origin from `FRONTEND_URL` only (no `*`); `supports_credentials => true`.

Verify:
- `curl -i http://localhost:8201/sanctum/csrf-cookie` → 204 with `Set-Cookie: XSRF-TOKEN=...` and a session cookie.
- Same request with `-H "Origin: http://localhost:8200"` → `Access-Control-Allow-Origin: http://localhost:8200` and `Access-Control-Allow-Credentials: true`.

### A4. Fortify (headless)
- Install Fortify through the container. Set `views => false`.
- Enable only what we need now: login and logout. Disable registration, password reset, email verification, profile/password updates and 2FA for now.
- Keep Fortify's built-in login rate limiting.

Verify: `docker compose exec backend php artisan route:list` shows `POST login` and `POST logout`, and no `register` route.

### A5. Current user endpoint
- `GET /api/user` behind `auth:sanctum`, returning an API Resource with only: `id`, `name`, `email`, `role: { value, label }`. Never return password hashes or tokens.

Verify: `curl -i -H "Accept: application/json" http://localhost:8201/api/user` → 401.

### A6. Feature tests
PHPUnit feature tests for:
- login succeeds with valid credentials;
- login fails with a wrong password (422) and does not reveal whether the email exists;
- `/api/user` returns 401 when not logged in;
- `/api/user` returns the user with `role.value` and `role.label` when logged in;
- logout ends the session.

Verify: `docker compose exec backend php artisan test` → all green.
**Commit point:** `Add roles, seed users and Sanctum SPA auth with Fortify`

---

## Part B: Frontend (Next.js 16)

Read the bundled Next.js docs before writing code. Note: in Next.js 16, `middleware.ts` is renamed to `proxy.ts`.

### B1. API client
- `docker-compose.yml` → `frontend.environment`: `NEXT_PUBLIC_API_URL: http://localhost:8201` (browser-side calls). Recreate the frontend container.
- `lib/api.ts`: a small `fetch` wrapper that
  - always sends `credentials: "include"` and `Accept: application/json`;
  - before `POST` requests, makes sure the CSRF cookie exists (`GET /sanctum/csrf-cookie`), then sends `X-XSRF-TOKEN` with the URL-decoded value of the `XSRF-TOKEN` cookie;
  - throws typed errors for 401, 422 and 429.
- Never store tokens or user data in localStorage.

### B2. Layout
- Header with the platform name/logo and a **„Вход“** button.
- When logged in: the user's name and an **„Изход“** button instead.
- Optional (from the task): current time and the logged-in user's ID.

### B3. Login page (`/login`)
- Email + password form, Bulgarian labels and messages.
- Errors: wrong credentials → „Невалиден имейл или парола.“; 429 → „Твърде много опити. Опитай отново след малко.“
- On success → redirect to `/dashboard`.

### B4. Dashboard (`/dashboard`)
- Loads `GET /api/user`. On 401 → redirect to `/login`.
- Greeting: **„Здравей, {name}! Ти си с роля: {role.label}.“**
  („Здравей“ is gender-neutral; „Добре дошъл/дошла“ would need the user's gender.)
- Role-based section: a config map from role to a list of buttons. Buttons are placeholders for later days (disabled, marked „Скоро“). At minimum, everyone sees „Разгледай AI инструменти“ and „Добави инструмент“; the owner also sees „Управление на потребители“.

### B5. Verify
Manually, in the browser, for **all 6 users**:
1. Log in → dashboard shows the correct name and role.
2. Refresh the page → still logged in.
3. Log out → back to logged-out state; opening `/dashboard` redirects to `/login`.
4. Wrong password → Bulgarian error message.

Run `docker compose exec frontend npm run lint`.
**Commit point:** `Add login page and role-aware dashboard`

---

## CLAUDE.md updates (at the end)
- Mark the roles and test users as implemented; update the test-user table to the 6 users above.
- Add the auth flow summary (Sanctum SPA cookies + Fortify, CSRF cookie, `NEXT_PUBLIC_API_URL`).
- Add a rule: user-facing UI text is in Bulgarian; code is in English.
- Decision log entries for: auth approach, role enum, Bulgarian UI, „Здравей“ greeting.
