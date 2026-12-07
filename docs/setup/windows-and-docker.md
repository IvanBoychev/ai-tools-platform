# Windows and Docker notes

Host: Windows, Docker Desktop (per-user install) with the WSL 2 backend.

- The project path contains a space (`D:\Web Dev\ai-tools-platform`). Always quote paths in shell commands.
- Claude Code runs shell commands through PowerShell here; `docker compose` commands are the same in any shell.
- `.gitattributes` enforces LF line endings. CRLF breaks scripts inside the Linux containers.
- `vendor/` and `node_modules/` live in Docker named volumes, not on the Windows disk (for performance).
- Next.js dev server runs with `--webpack` + `WATCHPACK_POLLING=true`. Turbopack (the Next.js 16 default) does not detect file changes on Windows bind mounts. Do not remove `--webpack` from the compose command.
- DB credentials live only in the root `.env`; Compose passes `DB_USERNAME`/`DB_PASSWORD` into the backend container, where they win over `backend/.env` (which must not set them). MySQL reads them only when its volume is first created.

## Permission errors in `storage/` or `bootstrap/cache`
Symptoms: e.g. HTTP 500, `tempnam(): file created in the system's temporary directory`.

php-fpm runs as `www-data`, but `docker compose exec backend php artisan ...` runs as root, so files it creates (`storage/logs/laravel.log`, cache and compiled views) are root-owned and php-fpm cannot write them.

Fix: `docker compose restart backend`. The entrypoint (`docker/php/entrypoint.sh`) re-applies `chown`/`chmod` on every container start. Do not run php-fpm as root.

## Tailwind under webpack
Tailwind is wired through PostCSS (`@tailwindcss/postcss` + `frontend/postcss.config.mjs`) in both dev (`--webpack`) and `next build` (Turbopack); `@tailwindcss/postcss` is pinned to exactly the same version as `tailwindcss` (currently 4.3.3); keep them in sync. `create-next-app` had also set up `@tailwindcss/turbopack`; under webpack it generated no utilities, and Day 5 Stage 5 removed it after comparing the built CSS with and without it (byte-identical, 44367 bytes), so Tailwind is not processed twice.

See also: [`day-1-bootstrap.md`](day-1-bootstrap.md) (one-time setup and troubleshooting), [`../decisions.md`](../decisions.md).
