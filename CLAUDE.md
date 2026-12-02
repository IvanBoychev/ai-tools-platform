# AI Tools Platform

## About the project
An internal company platform where teams share AI tools: they add tools, categorize them, recommend them based on their role, and discover them easily.
Roles: owner, backend, frontend, pm, qa, designer.
This is a learning project for the AI Vibecoding Academy. It is built incrementally, day by day. The environment is built from scratch (no starter kit).

## Status
**Day 1: environment setup.**
Sections marked *(planned)* do NOT exist in the code yet. Do not assume they exist; check the files before relying on them.
Update this file whenever something planned becomes real.

## Stack
- **Backend:** Laravel 13 on PHP 8.4 (PHP-FPM) + Nginx → `backend/`
- **Frontend:** Next.js 16 + React + TypeScript (App Router), Node 24 → `frontend/`
- **Database:** MySQL 8.4 (LTS)
- **Cache / queue:** Redis 8
- **Auth:** Laravel Sanctum *(planned; SPA cookie vs. token decided in Stage 2)*
- **Infrastructure:** Docker Compose. Host: Windows, Docker Desktop with the WSL 2 backend.

## Structure
```
ai-tools-platform/
├── backend/                # Laravel app (created by the bootstrap)
├── frontend/               # Next.js app (created by the bootstrap)
├── docker/
│   ├── php/Dockerfile      # PHP-FPM image for Laravel
│   ├── php/entrypoint.sh   # runs composer install if vendor/ is empty
│   └── nginx/default.conf  # Nginx → PHP-FPM
├── docs/setup/day-1-bootstrap.md  # one-time setup steps
├── docker-compose.yml
├── .env.example            # docker compose variables (copy to .env)
├── .gitattributes
├── .gitignore
└── CLAUDE.md
```

## Services and ports *(configured; verify with `docker compose ps`)*
| Service | Compose service | Host (browser) | Inside the Docker network |
|---|---|---|---|
| Next.js | `frontend` | http://localhost:8200 | `frontend:3000` |
| Laravel (via Nginx) | `nginx` | http://localhost:8201 | `nginx:80` |
| PHP-FPM | `backend` | — | `backend:9000` |
| MySQL | `mysql` | localhost:3307 (for DB clients) | `mysql:3306` |
| Redis | `redis` | — | `redis:6379` |

**Important:** containers talk to each other by service name (`mysql`, `redis`, `nginx`), NOT `localhost`.
- Laravel `.env`: `DB_HOST=mysql`, `REDIS_HOST=redis`
- Next.js code running **in the browser** → `http://localhost:8201`
- Next.js code running **on the server** (Server Components, route handlers) → `http://nginx`

## Commands
Run all commands from the project root.
```bash
docker compose up -d              # start everything
docker compose down               # stop everything
docker compose ps                 # container status
docker compose logs -f backend    # follow a service's logs

docker compose exec backend php artisan migrate
docker compose exec backend php artisan db:seed
docker compose exec backend php artisan migrate:fresh --seed   # resets the DB (local only!)
docker compose exec backend composer require <package>

docker compose exec frontend npm install <package>
docker compose exec frontend npm run lint
```

## Working rules
- **Never run `php`, `composer`, `npm`, `node` or `mysql` directly on the host.** The host has no PHP or Node; everything goes through `docker compose exec`.
- Never commit `.env` files. Keep `.env.example` up to date.
- Never hardcode passwords, keys or tokens in code.
- Before changing `docker-compose.yml` or a Dockerfile, briefly explain why the change is needed.
- Work in small steps. After each step, give a command to verify it and the expected result.
- The developer is a junior who is learning: briefly explain what you are doing and why.
- Everything is in **English**: communication with the developer and everything written to files (code, comments, docs, file and variable names, commit messages).
- When unsure about a version or an API, check the official documentation instead of guessing.

## Roles and test users *(planned)*
Roles: `owner`, `backend`, `frontend`, `pm`, `qa`, `designer`.

| Name | Role | Email |
|---|---|---|
| Ivan Ivanov | owner | ivan@admin.local |
| Elena Petrova | frontend | elena@frontend.local |
| Petar Georgiev | backend | petar@backend.local |

Users for pm, qa and designer will be added. Password: `password`, **local development only**.

## Windows notes
- The project path contains a space (`D:\Web Dev\ai-tools-platform`). Always quote paths in shell commands.
- Claude Code runs shell commands through Git Bash. `docker compose` commands are identical in PowerShell.
- `.gitattributes` enforces LF line endings. CRLF breaks scripts inside the Linux containers.
- `vendor/` and `node_modules/` live in Docker named volumes, not on the Windows disk (for performance).
- Next.js dev server runs with `--webpack` + `WATCHPACK_POLLING=true`. Turbopack (the Next.js 16 default) does not detect file changes on Windows bind mounts. Do not remove `--webpack` from the compose command.
- The root `.env` (Compose) and `backend/.env` (Laravel) both hold DB credentials and must stay in sync.
- **Permission errors in `storage/` or `bootstrap/cache`** (e.g. HTTP 500, `tempnam(): file created in the system's temporary directory`): php-fpm runs as `www-data`, but `docker compose exec backend php artisan ...` runs as root, so files it creates (`storage/logs/laravel.log`, cache and compiled views) are root-owned and php-fpm cannot write them. Fix: `docker compose restart backend`. The entrypoint re-applies `chown`/`chmod` on every container start. Do not run php-fpm as root.

## Decision log
- **Day 1:** custom Docker environment instead of the starter kit (fallback: switch to the starter kit if the infrastructure isn't running within ~3 hours).
- **Day 1:** Docker Desktop per-user install, WSL 2 backend (Docker VMM is still in beta).
- **Day 1:** project stays in `D:\Web Dev\` alongside other projects; the space in the path is handled by quoting.
- **Day 1:** Next.js dev uses webpack instead of Turbopack for working hot reload on Windows. Possible later upgrade: Docker Compose Watch (file sync) to get Turbopack back.
- **Day 1:** no subagents for now. Read-only review agents (e.g. security-reviewer) to be added after Day 2–3.
- **Day 1:** Tailwind is wired via PostCSS (`@tailwindcss/postcss` + `frontend/postcss.config.mjs`) because the dev server runs with `--webpack`. `create-next-app` had set it up with `@tailwindcss/turbopack`, which only works under Turbopack, so under webpack no utility classes were generated and the page was unstyled. `@tailwindcss/turbopack` is left installed but unused. `@tailwindcss/postcss` is pinned to exactly the same version as `tailwindcss` (currently 4.3.3); keep them in sync. If we ever switch back to Turbopack, check that Tailwind isn't processed twice (PostCSS and the Turbopack loader).
