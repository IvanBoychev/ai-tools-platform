# Windows and Docker notes

Host: Windows, Docker Desktop (per-user install) with the WSL 2 backend.

- The project path contains a space (`D:\Web Dev\ai-tools-platform`). Always quote paths in shell commands.
- Claude Code runs shell commands through Git Bash. `docker compose` commands are identical in PowerShell.
- `.gitattributes` enforces LF line endings. CRLF breaks scripts inside the Linux containers.
- `vendor/` and `node_modules/` live in Docker named volumes, not on the Windows disk (for performance).
- Next.js dev server runs with `--webpack` + `WATCHPACK_POLLING=true`. Turbopack (the Next.js 16 default) does not detect file changes on Windows bind mounts. Do not remove `--webpack` from the compose command.
- The root `.env` (Compose) and `backend/.env` (Laravel) both hold DB credentials and must stay in sync.

## Permission errors in `storage/` or `bootstrap/cache`
Symptoms: e.g. HTTP 500, `tempnam(): file created in the system's temporary directory`.

php-fpm runs as `www-data`, but `docker compose exec backend php artisan ...` runs as root, so files it creates (`storage/logs/laravel.log`, cache and compiled views) are root-owned and php-fpm cannot write them.

Fix: `docker compose restart backend`. The entrypoint (`docker/php/entrypoint.sh`) re-applies `chown`/`chmod` on every container start. Do not run php-fpm as root.

## Tailwind under webpack
Tailwind is wired via PostCSS (`@tailwindcss/postcss` + `frontend/postcss.config.mjs`) because the dev server runs with `--webpack`. `create-next-app` had set it up with `@tailwindcss/turbopack`, which only works under Turbopack, so under webpack no utility classes were generated and the page was unstyled. `@tailwindcss/turbopack` is left installed but unused. `@tailwindcss/postcss` is pinned to exactly the same version as `tailwindcss` (currently 4.3.3); keep them in sync. If we ever switch back to Turbopack, check that Tailwind isn't processed twice (PostCSS and the Turbopack loader).

See also: [`day-1-bootstrap.md`](day-1-bootstrap.md) (one-time setup and troubleshooting), [`../decisions.md`](../decisions.md).
