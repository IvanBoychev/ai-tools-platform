# Running outside a developer machine

**This repository is a development setup.** `docker-compose.yml` runs the Next.js **dev** server, uses a PHP image with the **development** `php.ini`, mounts the source code into the containers, keeps `vendor/` and `node_modules` in named volumes, and publishes MySQL on the host (port 3307). There is no production image and no deployment pipeline (both are out of scope, see [`docs/specs/day-5-finalization.md`](specs/day-5-finalization.md)).

This page lists what has to change before the application serves real users, so that nothing is forgotten. Items marked **(untested)** are recommendations that have not been run against this application. Reporting problems: [`SECURITY.md`](../SECURITY.md).

## Checklist

| # | Item | Why |
|---|---|---|
| 1 | `APP_ENV=production`, `APP_DEBUG=false` | With `APP_DEBUG=true` an error page shows stack traces, config values and environment details. The seeders also check the environment (below). |
| 2 | A fresh `APP_KEY`, kept secret | It encrypts cookies, the 2FA secrets and recovery codes in the database. Generate it once with `php artisan key:generate --show` and store it in the secret store. **Never change it afterwards** (everyone is logged out and every stored 2FA secret becomes unreadable) and never reuse the development key. |
| 3 | HTTPS everywhere, redirect HTTP to HTTPS | Session and CSRF cookies and passwords must not travel in clear text. |
| 4 | Cookie settings (below) | The session cookie is the credential. |
| 5 | CORS and Sanctum origins (below) | One fixed origin, no wildcards. |
| 6 | Secrets outside the repository | Real values only in the host's secret store or environment; `.env` files are never committed. |
| 7 | Cached config and routes | Faster boot and no stray `.env` reads. |
| 8 | Production images and processes | Replace the dev containers (below). |
| 9 | Security headers: HSTS, CSP, `nosniff` | Defence in depth against downgrade attacks, script injection and content sniffing. |
| 10 | Backups and a restore test | The database and the uploaded files are the only state. |
| 11 | Create the first accounts a different way | There is no registration and the seeders refuse to run in production. |

## Environment

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.com
APP_KEY=base64:...                # generated once, secret
LOG_LEVEL=warning                 # not "debug": logs must not collect request data
```

`UserSeeder` throws unless the environment is `local` or `testing` (its accounts and the owner's 2FA key are public), and `CategorySeeder` refuses to run in production. Do **not** work around this: never create the development accounts on a real system. A real deployment needs its own way to create the first owner and the team (a console command or a one-time script); the project has none yet, see the gaps below.

## Cookies, sessions and the domains

The browser calls the API directly from the frontend's origin with a cookie session, so **the cookie rules decide whether login works at all**:

| Setting | Development | Production |
|---|---|---|
| `SESSION_SECURE_COOKIE` | not set (cookie also sent over HTTP) | `true`: the session and XSRF cookies are sent over HTTPS only |
| `SESSION_SAME_SITE` (`config/session.php`) | `lax` | keep `lax`. The frontend and the API must be **the same site** (same registrable domain, e.g. `app.example.com` and `api.example.com`): a cookie is not sent on cross-site requests with `lax`. `localhost:8200` and `localhost:8201` are the same site, which is why development works |
| `SESSION_DOMAIN` | `null` | the shared parent domain with a leading dot, e.g. `.example.com`, so the browser sends the cookie to both the frontend and the API host |
| `SESSION_HTTP_ONLY` | `true` (default) | keep `true`: JavaScript must not read the session |
| `SESSION_LIFETIME` | 120 minutes | decide; shorter is safer |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:8200` | the frontend's host, **exactly** as the browser sends it in `Origin`/`Referer`, e.g. `app.example.com` (no scheme) |
| `FRONTEND_URL` | `http://localhost:8200` | the frontend's full origin, e.g. `https://app.example.com`. `config/cors.php` allows exactly this one origin (no regex, no `*`) and `supports_credentials` is on |

Check after changing any of them: log in, then look in DevTools → Application → Cookies: the session cookie (named after `APP_NAME`, `…-session`) is `HttpOnly` and `Secure` and has the right `Domain`; `XSRF-TOKEN` is `Secure`.

**Behind a load balancer or reverse proxy that terminates TLS**, Laravel only knows the request was HTTPS if the proxy is trusted. This repository does not configure trusted proxies (`bootstrap/app.php` has no `trustProxies`); add it for your proxy's addresses and send `X-Forwarded-Proto` **(untested)**.

`NEXT_PUBLIC_API_URL` is compiled into the frontend bundle at **build** time. Build the frontend with the production API URL (`https://api.example.com`), not `http://localhost:8201`.

## CORS

`config/cors.php` lists the paths the browser calls: `api/*`, `sanctum/csrf-cookie`, `login`, `logout`, `two-factor-challenge` and `user/*`. Every one of them also answers JSON only (`ForceJsonResponse`). A route the browser calls that is not in this list fails with a CORS error; tests walk the Fortify routes to catch that. Keep `allowed_origins` at the single production frontend origin.

## Production build and processes

- **PHP:** build a production image: `php.ini-production` instead of the development file, no Composer or Git in it, `composer install --no-dev --optimize-autoloader` at build time, code **baked into the image** (not a bind mount), `opcache.validate_timestamps=0`. Keep the upload limits in sync in PHP (`upload_max_filesize=5M`, `post_max_size=30M`) and Nginx (`client_max_body_size 30m`), as in `docker/php/uploads.ini` and `docker/nginx/default.conf`.
- **Frontend:** `next build` and `next start` (or a container that runs them), not `next dev --webpack`. The `WATCHPACK_POLLING` and `--webpack` flags in `docker-compose.yml` are for Windows bind mounts only.
- **Run as non-root** (a known gap, below), with a read-only root filesystem where possible and only `storage/` and `bootstrap/cache` writable.
- **Database and Redis:** do not publish MySQL (remove `ports: "3307:3306"`); keep both on a private network; use strong, unique credentials from the secret store. A Redis password is optional on a private network and recommended otherwise (`REDIS_PASSWORD`).
- **Drivers:** the application uses the database for sessions and `QUEUE_CONNECTION=database`, Redis for the cache only. Nothing in the application dispatches a queued job today and no worker runs in Compose; if a queued job or mail is ever added, run `php artisan queue:work` under a supervisor.

### Cached configuration and routes

After every deploy, run in the backend container:

```bash
php artisan optimize        # config + routes + events + views cache
php artisan migrate --force
```

Route and model bindings live in service providers (`AppServiceProvider`), not in closures in the route files, so `route:cache` is safe. After `config:cache`, `env()` is not read outside `config/`: the application only uses `config()`. Clear with `php artisan optimize:clear` when debugging.

## Security headers

None of these are set by the repository's Nginx today except `X-Content-Type-Options: nosniff` for `/storage/`.

- **HSTS** `Strict-Transport-Security: max-age=31536000; includeSubDomains` on the frontend and the API, **only once** HTTPS works on every host it covers. Start with a short `max-age` (a day) and raise it. Do not add `preload` without reading the preload requirements.
- **`X-Content-Type-Options: nosniff` on every API response.** Comments are the first free text that anyone writes and `GET` returns it unescaped as JSON; `nosniff` stops a browser from treating the response as something else. This is a backlog item (it needs an Nginx change, see [`docs/decisions.md`](decisions.md)).
- **CSP.**
  - API responses are JSON only, so a restrictive policy fits **(untested)**: `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`.
  - The frontend needs a **nonce-based** policy because Next.js and `next-themes` add inline scripts: set a per-request nonce (Next.js documents this for the App Router) and a policy such as `default-src 'self'; script-src 'self' 'nonce-…'; style-src 'self' 'unsafe-inline'; img-src 'self' data: <api origin>; connect-src 'self' <api origin>; frame-ancestors 'none'; base-uri 'self'; form-action 'self'`. The `data:` image source is needed for the 2FA QR code. This policy has **not been tested** against the app; test it in report-only mode first (`Content-Security-Policy-Report-Only`) and click through every page. The frontend never uses `dangerouslySetInnerHTML` for user text, which is what makes a strict CSP realistic.
- Also consider `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: DENY` (or `frame-ancestors`) and a `Permissions-Policy` that turns off unused features.

## Data, backups and uploads

The state of the application is **MySQL** and the **uploaded screenshots** in `backend/storage/app/public/` (served by Nginx from that folder; the `^~ /storage/` location must keep working and `storage:link` is not used). Redis holds only a cache and can be lost. Sessions are in MySQL, so a restore brings back the sessions that existed at the time of the dump.

Backup, tested on the development stack (a consistent dump without locking, then copy it out of the container):

```bash
docker compose exec -T mysql sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction --no-tablespaces "$MYSQL_DATABASE" --result-file=/tmp/backup.sql'
docker compose cp mysql:/tmp/backup.sql ./backup-$(date +%F).sql
docker compose exec -T mysql rm /tmp/backup.sql
```

(PowerShell: use `(Get-Date -Format yyyy-MM-dd)` instead of `$(date +%F)`.) Restore into an empty database (tested into a scratch database: 22 tables and all users came back):

```bash
docker compose cp ./backup-2026-12-07.sql mysql:/tmp/backup.sql
docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/backup.sql'
```

- The dump contains password hashes, 2FA secrets (encrypted with `APP_KEY`) and the audit log: store it **encrypted, outside the repository** (the repository's `.gitignore` does not exclude `*.sql`), with the `APP_KEY` kept separately.
- Back up `backend/storage/app/public/` (or the production object storage) on the same schedule, and keep the dump and the files from the same moment together.
- **Test the restore** on a scratch database regularly. A backup that was never restored is a hope.
- The audit log table is append-only at the application level; it has **no retention policy** yet, so it grows without limit.

## Known gaps (from the backlog)

These are known, accepted for the development setup and tracked in [`docs/decisions.md`](decisions.md):

| Gap | Effect | Direction |
|---|---|---|
| No `X-Content-Type-Options: nosniff` on API JSON | a browser could sniff a response whose type was changed by a proxy | add it in Nginx for all locations |
| Containers run as root (PHP-FPM workers run as `www-data`, but `artisan` and `composer` run as root; the entrypoint changes ownership of `storage/`) | a compromised process has more rights than needed | non-root user in the production images |
| EXIF data is not stripped from uploaded screenshots | a photo could leak the location or the device | re-encode uploads on the server (strip metadata) |
| the `e2e` CI job is not a required check | a red browser test does not block a merge | make it required after 5 green runs in a row on `main` (`docs/decisions.md`, Day 5 Stage 6) |
| `mlocati/php-extension-installer:latest` is not pinned in `docker/php/Dockerfile` | a build is not reproducible | pin a version or a digest |
| No daily cap on comments per user (10 a minute allows about 14 400 a day) | one user can fill the table | a second `perHour` limit in the `comments` limiter |
| Audit log retention | unbounded growth | a retention job or an export |
| No way to create users in production | the first owner cannot be created without a console | an Artisan command to create the owner with a generated password and 2FA setup |
| TOTP replay gap in Fortify's provider; the 2FA confirmation action is not throttled by the application | see the "From Stage 3a and the Stage 5 review" item in the Day 4 backlog | an own `TwoFactorAuthenticationProvider` and an own throttled `ConfirmTwoFactorAuthentication` |
| English text remains for 405, Fortify's 404 and `Origin mismatch.` | cosmetic | translate in the exception handler |

Before going live, also run the checks that exist: `docker compose exec backend php artisan test`, `vendor/bin/pint --test`, `composer audit` and `npm audit` (in the containers), and the `security-reviewer` agent on the release diff ([`docs/prompts/security-review.md`](prompts/security-review.md)).
