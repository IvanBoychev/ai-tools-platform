# Day 1 bootstrap (one-time)

Creates the Laravel and Next.js apps inside containers and starts the full stack.
Run every command from the project root (`D:\Web Dev\ai-tools-platform`).
Do the steps in order and verify each one before moving on.

## Why the apps are created in /tmp and then copied
`backend/vendor` and `frontend/node_modules` are Docker volume mount points, so the target folders are never empty.
`composer create-project` and `create-next-app` refuse to install into a non-empty folder.
So we create each app in `/tmp` inside the container and copy it over. Dependencies land in the volumes, and the source code lands on the Windows disk.

## 1. Compose environment file
Copy `.env.example` to `.env` and set `DB_PASSWORD` and `DB_ROOT_PASSWORD`. These are the only DB credentials in the project: Compose gives them to MySQL and to the backend container.

## 2. Build the PHP image
```bash
docker compose build backend
```
Expected: build finishes without errors.

## 3. Create the Laravel app
```bash
docker compose run --rm --no-deps backend sh -c "composer create-project laravel/laravel /tmp/app --no-interaction && cp -R /tmp/app/. /var/www/html/"
```
Expected: `backend/` contains `artisan`, `app/`, `routes/`, `.env`, etc.

## 4. Point Laravel at MySQL and Redis
In `backend/.env` set the following (do NOT set `DB_USERNAME`/`DB_PASSWORD`: Compose passes them from the root `.env`; `backend/.env.example` already has these defaults):
```
APP_URL=http://localhost:8201

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=ai_tools

REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
CACHE_STORE=redis
```
Remove the leading `#` from any of these lines that are commented out.

## 5. Create the Next.js app
```bash
docker compose run --rm --no-deps frontend sh -c "npx --yes create-next-app@latest /tmp/app --ts --app --tailwind --eslint --use-npm --disable-git --yes && cp -R /tmp/app/. /app/"
```
Expected: `frontend/` contains `package.json`, `app/`, `next.config.ts`, etc.

## 6. Start everything
```bash
docker compose up -d
docker compose ps
```
Expected: all 5 services are running; `mysql` and `redis` show `healthy`.

## 7. Run migrations (proves Laravel → MySQL works)
```bash
docker compose exec backend php artisan migrate
```

## 8. Check Redis from Laravel
```bash
docker compose exec backend php artisan tinker --execute="Cache::put('ping', 'pong'); echo Cache::get('ping');"
```
Expected: `pong`

## 9. Open in the browser
- http://localhost:8201 → 404 (the API has no welcome page since Day 5 Stage 5; use `/up` or `/api/...`)
- http://localhost:8201/up → Laravel health check
- http://localhost:8200 → Next.js start page
- Edit `frontend/app/page.tsx` and save. The page should update within a few seconds (hot reload).

## Troubleshooting
- `docker compose logs -f <service>` shows a service's logs.
- `entrypoint.sh: not found` or `\r` errors → the file has CRLF line endings; convert it to LF and rebuild.
- Port already in use → change the port in the root `.env` and run `docker compose up -d` again. The ports 8200/8201 are effectively fixed, though: they are also hardcoded in `backend/.env` (`FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `APP_URL`), `e2e/` (`playwright.config.ts`, `global-setup.ts`, `support/api.ts`), `.github/workflows/ci.yml`, the CORS/auth tests and the docs; changing one means changing all of them.
