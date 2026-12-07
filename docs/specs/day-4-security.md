# Day 4 spec: security, 2FA and administration

Read with `CLAUDE.md`, `docs/decisions.md` and `docs/specs/day-3-ui.md`.

## Goal of the day
- Secure login with working 2FA (TOTP + recovery codes)
- Working admin panel (approval queue, all tools with filters, audit log, settings)
- Partial caching in Redis (categories, tool counts, settings)
- Access split by role (route middleware + existing policies)
- From today: every change reaches `main` only through a PR with green CI

## Decisions

### D1. Git and GitHub workflow (repo is public)
- `main` is protected by a ruleset (set by the user in the GitHub UI): PR required (0 approvals, solo), required status checks `backend` and `frontend`, block force pushes, restrict deletions.
- One branch per day: `feat/day-4-security-admin`. One commit per stage (Conventional Commits, as before). Push after every stage. Draft PR after Stage 0. At the end: PR marked ready, **merge commit** (keeps the stage commits and the day boundary), branch deleted, tag `day-4`.
- Repo settings (user): merge commits only, auto-delete head branches, Secret scanning, Push protection, Dependabot alerts + security updates.
- `gh` CLI for PRs (`scoop install gh`, `gh auth login`).

### D2. 2FA method: TOTP through Fortify
- `Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])`. The columns already exist (kept on Day 1). Fortify's recovery codes (8, single use) act as the fallback.
- **Email OTP is deferred** (backlog). Today's challenge UI and the login flow must make it easy to add a second method later: a "use another method" switch with room for more options, and challenge handling in one place on the frontend.
- QR shown as `<img src="data:image/svg+xml;base64,…">`, not inline SVG via `dangerouslySetInnerHTML`. The secret key is shown as text for manual entry.

### D3. 2FA policy, set by the owner
- System setting `two_factor_policy` ∈ `owner` (default) | `all`. Stored in a `settings` table (key/value), read through the cache (D8).
- The owner role always requires 2FA. The setting cannot lower that.
- Enforcement: middleware `two-factor.required` on all authenticated API routes. A user who must have 2FA but has no **confirmed** 2FA gets `403 {"message": "…", "code": "two_factor_required"}`. Allowlist (must keep working): `GET /api/user`, logout, Fortify 2FA setup routes (enable, QR, secret key, confirm, recovery codes), confirm-password, confirmed-password-status. Keep the allowlist explicit and minimal.
- Switching to `all` does not log anyone out; users without 2FA are sent to setup on their next request.
- Disabling one's own 2FA while the policy requires it → 422 with a Bulgarian message. The UI hides the button and explains why.
- The owner can **reset another user's 2FA** (lost phone and lost codes): clears secret, codes and confirmed_at. Not allowed on oneself. Requires password confirmation and is audited.

### D4. Tool approval
- `tools.status` enum `pending | approved | rejected` (PHP enum, indexed), `reviewed_by` (nullable FK users, null on delete), `reviewed_at`, `rejection_reason` (≤ 500 chars).
- Migration backfills existing tools to `approved`.
- Create by non-owner → `pending`. Create by owner → `approved`.
- Update by non-owner of an `approved` or `rejected` tool → `pending` (clears review fields). Reason: otherwise an approved URL can be swapped silently. Update by owner → status unchanged.
- Owner transitions: pending → approved/rejected, rejected → approved, approved → rejected (takedown). Same-state transition → 422. Reject requires a reason.
- `status`, `reviewed_by`, `reviewed_at` and `rejection_reason` are never fillable from the tool form request.

### D5. Visibility
- `Tool::scopeVisibleTo(User $user)`: owner sees all; everyone else sees `approved` OR their own tools.
- Applied everywhere tools are read: list, detail, `?mine=1`, dashboard "recent", search, category counts.
- An invisible tool returns **404** (not 403), so its existence does not leak.
- Category counts = approved tools only (same for everyone, which makes them cacheable).
- Edit/delete rules unchanged (creator or owner). The author can delete their own pending/rejected tool.

### D6. Role middleware vs policies
- Middleware `role:<roles>` (`EnsureUserHasRole`, comma list, alias in `bootstrap/app.php`) is the coarse gate per route group: `/api/admin/*` uses `auth:sanctum` + `role:owner` + `two-factor.required`.
- Policies remain the per-object rule (who may edit this tool). Both are tested.
- Frontend `/admin/*` layout guard and nav filtering are UX only (Day 1 decision: no `proxy.ts` guard).

### D7. Audit log
- Table `audit_logs`: `id`, `user_id` (nullable, null on delete), `action` (string), `subject_type`, `subject_id` (nullable, no FK: the subject may be deleted), `subject_label` (name snapshot), `metadata` (JSON), `ip`, `user_agent` (≤ 255), `created_at` only.
- Append-only: no update/delete in the model or the API. No retention job today (backlog).
- Actions: `auth.login`, `auth.login_failed` (user_id null, lowercased email in metadata), `auth.logout`, `auth.two_factor_challenge_failed`, `auth.recovery_code_used`, `auth.two_factor_enabled`, `auth.two_factor_disabled`, `auth.recovery_codes_regenerated`, `tool.created`, `tool.updated` (metadata: changed field names, old/new status), `tool.deleted`, `tool.approved`, `tool.rejected` (reason), `admin.two_factor_reset`, `settings.updated` (old/new value).
- **Never log** passwords, TOTP codes, recovery codes, secrets, session IDs or tokens.
- Auth events through listeners on Laravel/Fortify events (verify the real event class names in `vendor/laravel/fortify/src/Events`). Tool and admin events through an `AuditLogger` service called in the action layer, inside the same transaction.

### D8. Redis cache (partial, by design)
- Cache store `redis` in Docker (check `CACHE_STORE`). Tests keep the `array` store.
- Keys: `categories:with-counts` (categories + approved tool counts), `tools:status-counts` (for the admin badge), `settings:two_factor_policy`.
- TTL 1 h as a safety net, plus explicit `Cache::forget` on change: tool create/update/delete/status change, category create/update/delete, settings update. Invalidate **after commit** (`DB::afterCommit` or `afterCommit` listeners) so a rolled-back transaction or a concurrent read cannot store stale data.
- No per-user data in shared keys. Status counts are served only to the owner.
- No cache tags (plain keys work the same with the array driver in tests).

### D9. Password confirmation for sensitive actions
- Fortify `password.confirm` (JSON returns 423) on: enabling/disabling 2FA, regenerating recovery codes, changing `two_factor_policy`, resetting another user's 2FA.
- Frontend: one shared handler for 423 → password dialog → `POST /user/confirm-password` → retry the original request once.

### D10. Login
- Fortify JSON login returns `{"two_factor": true}` when a challenge is needed → same page switches to the challenge step: code field (`autocomplete="one-time-code"`, `inputmode="numeric"`), switch to recovery code, back to login.
- Fix the backlog item **Login CSRF order**: fetch the CSRF token after the guest session probe, so the 419 + retry no longer happens.
- Rate limits: verify the Fortify `login` and `two-factor` limiters are active, and throttle `confirm-password`. Bulgarian 429 message with `Retry-After`.

### D11. Dev seed and e2e
- The seeded owner gets a **confirmed 2FA with a fixed, dev-only secret** (a constant in the seeder, documented like the seed passwords, which are already public). The seeder refuses to run outside `local`/`testing`.
- A 7th seeded user for 2FA flow tests: `Тодор Тестов`, role `qa`, `twofa@qa.local`, no 2FA at seed time.
- E2E computes TOTP with `otplib` (devDependency in `e2e/`) from the same secret (`E2E_OWNER_TOTP_SECRET`, default = seeder constant).
- If Fortify rejects a reused code (replay protection) in quick consecutive logins, the helper waits for the next 30 s window. Verify how Fortify behaves before writing the helper.
- **Clock drift gotcha:** TOTP depends on the container clock. WSL2 can drift after sleep. If valid codes fail, compare `docker compose exec backend date` with the host clock.

### D12. Agents (Claude Code subagents)
- `security-reviewer` (read-only, Opus) after Stages 2 and 3a and on the full PR in Stage 5. `test-runner` (Haiku) for test runs.
- No parallel agents or worktrees: one Docker stack and one database, and the stages depend on each other.
- The main session fixes findings. The reviewer never edits.

## Stage 0: GitHub hygiene, CI, agents (effort medium, Boost off)
1. Check that the working tree is clean and `main` is up to date with `origin`. Create `feat/day-4-security-admin`. First commit: this spec (`docs: Day 4 security spec`).
2. Add the git rules to `CLAUDE.md` (short):
   - Never commit or push to `main`; work on the day's branch.
   - Run `git status` and `git diff --stat` before every commit; never stage `.env*`, `e2e/.auth`, screenshots, `storage/`.
   - No force push, no rewriting pushed commits, no blind `git add -A`.
   - One commit per stage, Conventional Commits, push after each stage.
3. Add `.claude/agents/security-reviewer.md` and `.claude/agents/test-runner.md` (content in the appendix).
4. `.github/workflows/ci.yml`:
   - Triggers: `pull_request` to `main`, `push` to `main`. `permissions: contents: read`. `concurrency` with `cancel-in-progress`.
   - Job `backend`: PHP version and extensions as in the backend image, Composer cache, MySQL 8 + Redis services, `php artisan test` with `DB_CONNECTION=mysql`, `vendor/bin/pint --test`.
   - Job `frontend`: Node version as in the frontend image, `npm ci`, lint, `tsc --noEmit`, and `next build` if it builds without the backend.
   - E2E not in CI today (Day 5 decision).
   - Local tests stay on SQLite. CI on MySQL is the point: fix real differences in a separate commit (`fix: … on MySQL`). Do not skip tests.
5. `.github/dependabot.yml`: `github-actions` ecosystem, weekly. Package ecosystems: alerts only (from Settings), to keep the noise low.
6. `.github/pull_request_template.md`: Summary · Stages/commits · Tests (backend N, e2e N) · Manual checks · Security notes · Screenshots.
7. Push and open a draft PR with `gh pr create --draft`.

**Verify:** CI green on the PR. **Stop:** the user sets up the ruleset (status checks become selectable after the first run) and the security settings.
**Commits:** `docs: Day 4 security spec`, `chore: git rules and Claude Code agents`, `ci: GitHub Actions for backend and frontend` (+ MySQL fixes if needed).

## Stage 1: approval model, visibility, audit log (effort high, Boost on)
- Migrations and enums for D4. `audit_logs` table, model and `AuditLogger` (D7), tool actions logged.
- `scopeVisibleTo` applied to every read path (D5). Status logic in the create/update actions.
- API resources include `status`, `rejection_reason`, `reviewed_at` for the author and the owner only.
- Seeder: a few pending and rejected tools from different roles, for the admin UI.
- Tests:
  - Visibility matrix (role × status × endpoint, incl. 404 for invisible tools, category counts, dashboard recent, `?mine=1`).
  - Status on create/update per role; non-fillable status fields.
  - Audit entries for tool actions; no update/delete path for audit rows.
- Run tests through `test-runner`.

**Commit:** `feat: tool approval status, visibility rules and audit log`

## Stage 2: admin API, role middleware, Redis cache (effort high, Boost on)
- `EnsureUserHasRole` + alias `role`. Admin group under `/api/admin` (D6). The 2FA middleware is added to the group in Stage 3a.
- Endpoints:
  - `GET /api/admin/tools`: filters `status`, `category`, `role` (author's role), `q`, `page`. Validation with Bulgarian messages.
  - `POST /api/admin/tools/{tool}/approve`
  - `POST /api/admin/tools/{tool}/reject` with `{reason}`
  - `GET /api/admin/stats`: counts by status, cached
  - `GET /api/admin/audit-logs`: filters `action` (prefix, e.g. `auth.`), `user`, `from`, `to`, `page`; newest first
- Cache per D8, incl. the existing categories endpoint.
- Tests:
  - Middleware: non-owner → 403 on every admin route, guest → 401.
  - Transitions per D4; audit rows for approve/reject.
  - Cache: second call makes no DB query (`DB::listen` count), invalidation after each change, no invalidation on rollback.
- Then run `security-reviewer` on `main...HEAD` and fix High/Medium findings.

**Commit:** `feat: admin API, role middleware and Redis caching`

## Stage 3a: 2FA backend (effort high, Boost on)
- Enable the Fortify feature (D2). `settings` table + `two_factor_policy` (D3, cached per D8). Middleware `two-factor.required` with the explicit allowlist; added to all authenticated routes incl. the admin group.
- `GET/PUT /api/admin/settings` (PUT behind `password.confirm`). `POST /api/admin/users/{user}/two-factor/reset` (`password.confirm`, not self). `GET /api/users` gets a `two_factor_enabled` boolean (never secrets).
- Disable guard (D3), throttles (D10), audit listeners (D7). Seeder per D11.
- Tests:
  - Full Fortify flow (enable → confirm → challenge with TOTP → recovery code single use).
  - Wrong code throttled.
  - Policy matrix (`owner`/`all` × role × has 2FA) incl. the allowlist.
  - Disable guard; reset rules; 423 without password confirmation.
  - Audit rows exist and contain no secrets (assert that the metadata contains no code or secret).
- Then run `security-reviewer` focused on 2FA bypass paths.

**Commit:** `feat: TOTP two-factor authentication with owner-controlled policy`

## Stage 3b: 2FA frontend and e2e (effort high, Boost off)
- Login challenge step (D10) incl. the CSRF order fix. Global handlers: 403 `two_factor_required` → `/profile/security?setup=1`; 423 → password dialog (D9).
- `/profile/security`, linked from Профил and the user menu:
  - Status, enable flow (QR + key → code → recovery codes shown once, with copy, download `.txt` and a „Записах ги“ checkbox before „Готово“).
  - Regenerate codes; disable (hidden with an explanation when required).
- E2E per D11:
  - Owner login with TOTP (auth setup).
  - Recovery code login.
  - Enable flow on `twofa@qa.local`, then disable/reset in teardown.
  - Wrong code message.
  - Policy `all` redirect: serial project that runs last and restores the policy in teardown.
  - Console guard stays strict; axe on `/profile/security` and the challenge step.

**Commit:** `feat: 2FA login challenge and security settings UI`

## Stage 4: admin panel UI (effort medium, Boost off)
New UI, so: optionally connect the **Carbon MCP** (project note outside the repo) for Data table, Tag and Notification guidance. Principles only, our tokens.
- Nav item „Администрация“ (owner) with the pending count. `/admin` with sub-navigation as links:
  - **Чакащи (N)**: queue with name, author + role tag, category, date, link to detail; „Одобри“ and „Откажи“. „Откажи“ opens a dialog with a required reason (≤ 500, counter).
  - **Инструменти**: table (md+) / stacked list (below md): Име, Категория, Автор, Роля, Статус, Обновен. Filters status/category/role in the URL (same pattern as `/tools`).
  - **Одит лог**: Кога, Кой, Действие (Bulgarian labels map), Обект, IP; filters action group and user; pagination.
  - **Настройки**: 2FA policy (radio, with the consequence spelled out); save → password confirmation.
- `/users`: 2FA column + „Нулирай 2FA“ (AlertDialog, focus on „Отказ“).
- Status tags „Чака одобрение“ / „Одобрен“ / „Отказан“ as new tokens in `globals.css` for both themes, with computed contrast (≥ 4.5:1 text). On the profile list, and as a banner on the tool detail (with the rejection reason) for the author/owner.
- Toasts: „Одобри“ → „Инструментът е одобрен“, „Откажи“ → „Инструментът е отказан“.
- E2E: approve and reject flow (create as frontend → owner approves → visible to qa; reject → author sees the reason), admin 403 for non-owner, axe on the admin pages in both themes.

**Commit:** `feat: admin panel with approval queue, filters, audit log and settings`

## Stage 5: security review, stabilisation, merge (effort high)
1. `security-reviewer` on the whole PR diff (`main...HEAD`). Fix High/Medium; list Low in the PR description.
2. Full runs through `test-runner`: backend + e2e. CI green.
3. Manual checklist (user):
   - Scan the QR with a real Google Authenticator; log in.
   - 6 wrong codes → throttled.
   - A recovery code works once only.
   - Policy `all` → qa is forced into setup; owner resets that 2FA.
   - Approve/reject in two browsers (owner + author).
   - Audit log shows each step and no secrets.
   - `docker compose exec redis redis-cli --scan` shows the cache keys; a new tool updates the counts.
   - Keyboard pass through the challenge and the admin pages.
4. PR description from the template, mark ready, merge commit, delete branch, `git tag day-4 && git push --tags`.

## Backlog added today
- Email OTP as a second 2FA method (Mailpit in dev).
- Audit log retention/pruning.
- Claude Code review in GitHub Actions on PRs.
- E2E in CI.
- WebAuthn/passkeys (Fortify columns exist).

## Appendix: agent files

`.claude/agents/security-reviewer.md`
```markdown
---
name: security-reviewer
description: Read-only security review of the current branch against main. Use after an auth, authorization or admin stage and before marking a PR ready. Reports findings, never edits files.
tools: Read, Grep, Glob, Bash, PowerShell
model: opus
---
You are a security reviewer for a Laravel 13 (Fortify, Sanctum cookie auth) + Next.js app running in Docker.
Never edit, create or delete files. The shell (Bash or PowerShell, whichever you have) is only for read-only commands: git diff/log/show,
`docker compose exec -T backend php artisan route:list --json`, grep. Do not chain commands with `&&` (Windows PowerShell 5.1).

Scope: `git diff main...HEAD` plus the code it touches. Read docs/specs/day-4-security.md for the intended rules.

Check:
- Authorization: every new route has auth + the right middleware/policy; IDOR; invisible tools must 404;
  leaks of pending/rejected tools through lists, search, counts, dashboard, filters, resources.
- 2FA: endpoints reachable before the challenge completes; middleware allowlist too broad; replay;
  recovery codes single use; disable/reset rules; policy enforcement; throttling; 423 password confirmation.
- Mass assignment and validation (status/review fields never from the request).
- Audit: every sensitive action logged; no passwords, codes, secrets or tokens in logs; append-only.
- Cache: no per-user data in shared keys; invalidation after commit; owner-only data not exposed.
- Secrets or .env content in the diff; CORS/CSRF/cookie config changes.
- Frontend: dangerouslySetInnerHTML, secrets in storage or URLs, security decisions made only on the client.

Output: findings ranked High / Medium / Low, each with file:line, a concrete attack scenario and a suggested fix.
Then a short "checked, no issues" list. No praise, no general advice.
```

`.claude/agents/test-runner.md`
```markdown
---
name: test-runner
description: Runs backend tests (optionally filtered) or the Playwright e2e suite and returns only the summary and failures. Use instead of running test suites in the main session.
tools: Bash, PowerShell
model: haiku
---
Use whichever of the Bash or PowerShell tools you have. Commands must also work in Windows PowerShell 5.1: never chain with `&&`.

Backend, from the project root: `docker compose exec -T backend php artisan test --compact` (add `--filter=<name>` if given).
E2E (host): run `npx playwright test --reporter=line` with the `e2e` folder as the working directory (add a file or `-g` if given). Set the working directory in the tool call or with a separate `Set-Location e2e` command, not with `cd e2e && ...`.

Report only:
- passed / failed / skipped counts and duration
- for each failure: test name, file:line, the assertion or error message (max 10 lines each)

Do not edit files and do not try to fix anything. If a failure looks flaky, rerun that one test once and say so.
```
