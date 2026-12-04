# Decision log

Full reasoning behind project decisions. `CLAUDE.md` keeps a one-line summary of each; new decisions are added here with their "why" and summarized there.

## Day 1
- Custom Docker environment instead of the starter kit (fallback: switch to the starter kit if the infrastructure isn't running within ~3 hours).
- Docker Desktop per-user install, WSL 2 backend (Docker VMM is still in beta).
- Project stays in `D:\Web Dev\` alongside other projects; the space in the path is handled by quoting.
- Next.js dev uses webpack instead of Turbopack for working hot reload on Windows. Possible later upgrade: Docker Compose Watch (file sync) to get Turbopack back.
- No subagents for now. Read-only review agents (e.g. security-reviewer) to be added after Day 2–3.
- Tailwind is wired via PostCSS (`@tailwindcss/postcss` + `frontend/postcss.config.mjs`) because the dev server runs with `--webpack`. `create-next-app` had set it up with `@tailwindcss/turbopack`, which only works under Turbopack, so under webpack no utility classes were generated and the page was unstyled. `@tailwindcss/turbopack` is left installed but unused. `@tailwindcss/postcss` is pinned to exactly the same version as `tailwindcss` (currently 4.3.3); keep them in sync. If we ever switch back to Turbopack, check that Tailwind isn't processed twice (PostCSS and the Turbopack loader).
- Laravel Boost MCP runs via `docker compose exec -T backend` from a root `.mcp.json` (the host has no PHP). The Boost Tailwind skill was dropped because the UI is Next.js, not Blade.
- CORS keeps a single fixed `allowed_origins` entry (`FRONTEND_URL`) instead of a regex pattern (rejected because a badly anchored pattern is a common CORS hole): the library then always sends that origin, even for a foreign `Origin`, and the browser blocks the mismatch; with several origins it switches to echo mode with `Vary: Origin` by itself.
- Fortify runs headless (`views => false`, `features => []`): only `POST /login` and `POST /logout` are active, and registration is disabled. Its two-factor and passkeys migrations are kept (nullable columns / an unused table, standard and possibly useful later) and the published `app/Actions/Fortify` classes stay because `FortifyServiceProvider` references them. `laravel/passkeys` is pre-1.0 (0.3.0): fine while the feature is off, but check its stability before enabling passkeys.
- Auth is Sanctum SPA (cookie) authentication + headless Fortify, not API tokens. The session sits in an HttpOnly cookie that XSS cannot steal (unlike a token in localStorage), CSRF is handled by the `XSRF-TOKEN` cookie + `X-XSRF-TOKEN` header, and `localhost:8200` and `localhost:8201` are the same site (cookies ignore ports). Registration is disabled: accounts come from seeding.
- One role per user: a `role` string column cast to the backed enum `App\Enums\Role`, with a `label()` for display. Simple now; if users ever need several roles, this becomes a separate table.
- The UI is in Bulgarian; code, comments and identifiers stay in English.
- The dashboard greeting is „Здравей, {name}!“ because it is gender-neutral; „Добре дошъл/дошла“ would need the user's gender.
- CORS `max_age` is 0, so the browser sends a preflight `OPTIONS` before every credentialed POST. Raising it (e.g. 600) is a possible later optimization, not a security issue.

## Day 3
- Playwright runs on the Windows host in `e2e/` (own `package.json`), a documented exception to "never run npm on the host". The browser calls the API at `localhost:8201` while CORS and the session cookie are bound to `localhost:8200`; inside a container `localhost` is the container itself, and `host.docker.internal` is a different origin, which breaks CORS and cookies. The stack must already be running (no `webServer` in the config). Logins are done once per role in a `setup` project and stored as `storageState` files (gitignored), because login is rate limited to 5 per minute per email. Tests create their own data (`E2E smoke …` prefix) and delete it.
