# Day 5: Finalisation, stability, documentation

Spec for Day 5 of the AI Tools Platform. Read with `CLAUDE.md`, `docs/decisions.md` and the earlier specs in `docs/specs/`.

**Goal of the day:** the project is ready for real use and for presentation. A reviewer who has never seen it can clone the repo, start it from the README alone, log in as every role and understand how it was built with AI.

**Assignment checklist → where it is covered**

| Assignment item | Stage |
|---|---|
| Review and optimise the project structure | 5 |
| README: installation, Docker, adding tools, roles and permissions | 7 |
| Docs: AI agents, starter prompts for a development agent | 7 |
| Code review: anything unnecessary? fix what did not work well | 2, 5 |
| (Bonus) comments and ratings for tools | 4a, 4b |
| Working app, docs that let someone else start it, final cleanup, ready to present | 6, 8 |

Carried over from Day 4: guest home redirect and approved-only catalogue (Stage 1), the two 500s (Stage 2), e2e in CI (Stage 6).

---

## Decisions

**D1. Home page.** Guest on `/` → redirect to `/login`; logged-in user on `/` → `/dashboard`. The guest landing page is removed (component, route, tests, copy). The README and the GitHub repo description explain the platform.

**D2. Catalogue = approved tools only, for everyone (incl. the owner).**
- `GET /api/tools` returns approved tools only. `?mine=1` returns the caller's own tools in any status (used by Профил).
- Tool detail keeps the `visibleTo` rule from Day 4, so direct links from Профил and Администрация still work (author sees own pending/rejected, owner sees all).
- Tag filter: tags of approved tools only. Category counts are already approved-only.
- Status tags stay in Профил and Администрация; the catalogue no longer needs them.
- Update the Day 4 Stage 1 visibility tests and `status-visibility.spec.ts` to the new rule (do not delete the coverage, move it).

**D3. Ratings.**
- 1–5 whole stars, one rating per user per tool (`unique(user_id, tool_id)`), can be changed or removed.
- Only **approved** tools can be rated. A tool the caller cannot see → 404 (existing scoped binding). A visible but non-approved tool (author, owner) → 422 with „Инструментът още не е одобрен.“
- **The author cannot rate their own tool** → 403 with a Bulgarian message. Prevents self-promotion; the owner rating someone else's tool is fine.
- When an approved tool goes back to pending after an edit, its ratings are kept but not shown and not accepted until it is approved again.
- API returns `rating: { average: number|null (1 decimal), count: number, mine: number|null }` on the tool resource (list and detail). Computed with `withAvg`/`withCount` in the same query (no N+1); not cached (the list is per user and per filter).
- Not audited (noise, no security value).

**D4. Comments.**
- Plain text, 1–1000 characters after trim, whitespace-only rejected. Rendered as text (no markdown, no HTML), line breaks preserved with CSS (`white-space: pre-line`).
- Only on **approved** tools (same 404/422 rules as D3). The author **can** comment on their own tool (answering questions).
- Author can edit and delete their own comment. The owner can delete any comment (moderation); the owner cannot edit someone else's comment.
- `edited` flag in the resource when the body changed after creation (not when only timestamps moved).
- Hard delete. A deletion **by the owner of someone else's comment** is audited (`comment.deleted_by_owner`: tool id, comment id, author id, no body). Author's own edits/deletes are not audited.
- Throttle: creating comments 10/min per user.
- List: newest first, paginated (20 per page, „Покажи още“).
- A comment on a tool the caller cannot see → 404 for every comment endpoint too (the comment binding must check the parent tool's visibility, not only the comment id).
- Deleting a tool deletes its ratings and comments (FK cascade). Deleting a user: follow the existing rule for that user's tools; decide in the Stage 4a plan and record it in `docs/decisions.md`.

**D5. E2E in CI.** A separate `e2e` job in `ci.yml` that runs the Docker stack and the full Playwright suite on every PR and push to `main`. **Not a required check** at first; after it has been green and stable on several runs it can be added to the ruleset (record the decision either way). The required checks `backend` and `frontend` stay unchanged (job names must stay plain).

**D6. Documentation language: English.** README, `docs/`, `SECURITY.md`, prompts and the GitHub repo description are in English. UI copy stays Bulgarian; where the docs name a UI element, give the Bulgarian label with a short English gloss, e.g. „Администрация“ (Admin).

**D7. Carbon compliance check of the whole frontend** with the IBM Carbon MCP server (setup and limits in the project note `claude/carbon-mcp.md`, summarised in Stage 3). Read-only audit first, report in `docs/carbon-audit.md`, then fixes in a separate step. Carbon stays a source of principles and tokens: **no `@carbon/*` packages, no generated Carbon React components.**
- **Order:** the audit and fixes (Stage 3) run **before** the new ratings/comments UI (Stage 4b), so the new UI is built on corrected tokens and components and follows Carbon guidance from the first line.
- The MCP server is set up once before Stage 3, enabled for Stages 3 and 4b, disabled with `/mcp` for backend stages (4a) and after 4b.

**D8. Cleanup changes no behaviour.** Stage 5 removes and reorganises; any behaviour change found there is a bug fix with its own test and its own commit. All tests stay green after each commit.

**D9. Structure changes are conservative.** Move files only when the gain is clear (a reviewer would otherwise be confused). No big renames of folders that CI, Docker, agents or docs refer to without updating all of them in the same commit.

---

## Stage 0: Branch, spec, draft PR
Effort: low.

- `git switch main; git pull` → `git switch -c feat/day-5-finalization`.
- Add this file as `docs/specs/day-5-finalization.md`. Commit `docs: Day 5 finalisation spec`.
- Push, open a **draft** PR with the PR template (`--body-file`, never `--body` from PowerShell).

## Stage 1: Home redirect and approved-only catalogue (D1, D2)
Effort: medium. Laravel Boost: on.

**Backend**
- `GET /api/tools`: approved only by default; `?mine=1` → own tools, any status. Other filters keep working with both.
- Tags endpoint: tags of approved tools only.
- Tests: non-owner, owner and guest (401) on the list; `?mine=1` for a user with tools in all three statuses; detail still returns own pending/rejected and, for the owner, all statuses; tags list excludes tags used only on non-approved tools.

**Frontend**
- `/` redirect for guest and logged-in user (server-side if the current auth check allows it, otherwise the existing client guard; no flash of a landing page).
- Remove the landing page and anything only it used.
- Профил uses `?mine=1`. Catalogue cards no longer render status tags (they can never appear there now).
- Update `status-visibility.spec.ts`: pending/rejected tools are absent from the catalogue for every role, present in Профил (author) and Администрация (owner), detail links work.

**Done when:** backend + e2e green, `/` behaves for both states, the catalogue as owner shows only approved tools.

## Stage 2: Stability fixes
Effort: high for the two 500s, medium for the rest.

Write a failing test that reproduces each bug **before** the fix.

1. **Fortify routes on non-JSON requests → 500.** A request to a Fortify route without `Accept: application/json` must never return a 500 or try to render a Blade view. Make Fortify/auth routes always answer JSON (e.g. `shouldRenderJsonWhen` for these paths or a middleware that forces JSON), keep CORS and the existing status codes. Test without the Accept header.
2. **2FA challenge after an owner reset → 500.** User is at the challenge step, the owner resets their 2FA, the user submits a code. Expected: a clean 4xx (session in the challenge state cleared, message „Двуфакторната защита е нулирана. Влез отново.“), frontend returns to the login form. Backend test + e2e if feasible within the login budget.
3. **Bulgarian text for policy 403s** („This action is unauthorized.“ → „Нямаш права за това действие.“) and the **423** body („Потвърди паролата си, за да продължиш.“). Check what the frontend shows for each.
4. **Pending badge** refreshes on every route change (owner only, cheap request or reuse `tools:status-counts`).
5. **`can.review`** in `ToolResource`; the UI shows review buttons by this flag instead of by role.
6. **Tool URL in the approval queue** (L4), as an external link with `rel="noopener noreferrer"`.
7. **DB unique violation → 422** with a field error instead of a 500 (category name, tag, any other unique column found).

Rule: if a P2 item (3–7) grows beyond about an hour, stop, note it in the backlog and move on.

Run `security-reviewer` on the Stage 2 diff (items 1 and 2 touch the auth flow).

## Stage 3: Carbon compliance check of the whole frontend (D7)
Effort: high for the audit, medium for the fixes.

**Setup (once, by the user, before this stage):** add the Carbon MCP server to Claude Code with the exact `claude mcp add …` command from the Carbon onboarding page (https://www.carbondesignsystem.com/getting-started/carbon-mcp/onboarding-and-setup), sign in with an IBMid, check `claude mcp list` shows it. Do not install the `carbon-builder` skill (it would auto-trigger and generate Carbon React code). Keep it configured; disable it with `/mcp` for Stage 4a (backend) and enable it again for 4b.

**3a. Audit (read-only, plan mode):**
- Compare `frontend/app/globals.css` tokens (type scale, spacing, motion, theme colours, status/tag colours, focus) and `frontend/components/ui/` + every page against Carbon guidance, using the server's docs/code search and audit tools.
- Include the overlays not yet covered by axe: user menu, mobile Sheet, all dialogs, toasts.
- Output `docs/carbon-audit.md`: findings ranked (must-fix: accessibility or clear inconsistency; should-fix; won't-fix with reason, e.g. intentional SoftArt colours), each with file, Carbon reference, proposed change.
- Add a short **"Carbon rules for new UI"** section at the end of the report (the patterns Stage 4b must follow: rating input, comment list, inline edit, empty state, pagination link) and, if they are lasting rules, a few lines in `CLAUDE.md`.
- Note what the MCP server could and could not do (tool behaviour, limits) for the Day 5 summary.

**3b. Fixes:** must-fix items and cheap should-fix items, in small commits. Screenshot tests updated deliberately (review the diffs, do not blanket-update). axe on every overlay.

## Stage 4a: Ratings and comments, backend (D3, D4)
Effort: high. Laravel Boost: on. Carbon MCP: off.

- Migrations: `tool_ratings` (`id`, `tool_id` FK cascade, `user_id` FK, `rating` tinyint unsigned, timestamps, `unique(tool_id, user_id)`, check 1–5 in validation; DB check constraint if MySQL 8.4 + SQLite tests both support it), `tool_comments` (`id`, `tool_id` FK cascade, `user_id` FK, `body` text, timestamps, index `(tool_id, created_at)`).
- Models, factories, Policies (`ToolRatingPolicy`/`CommentPolicy` or methods on existing policies, follow the project's pattern).
- Endpoints (all behind `auth:sanctum` + `two-factor.required`, classified in the route-walk tests):
  - `PUT /api/tools/{tool}/rating` `{ rating: 1..5 }` → 200 with the updated `rating` object
  - `DELETE /api/tools/{tool}/rating` → 200 with the updated `rating` object (idempotent)
  - `GET /api/tools/{tool}/comments?page=` → paginated, newest first, each item `{ id, body, author: { id, name }, created_at, updated_at, edited, can: { update, delete } }`
  - `POST /api/tools/{tool}/comments` `{ body }` → 201, throttled 10/min per user
  - `PATCH /api/comments/{comment}` `{ body }` → author only
  - `DELETE /api/comments/{comment}` → author or owner; owner deleting another user's comment writes the audit entry in the same transaction
- `{comment}` binding resolves through a tool the caller can see (invisible tool → 404 identical to a missing id, same as the scoped `{tool}` binding; `route:cache`-safe).
- `ToolResource` gets `rating` (D3). List query uses `withAvg`/`withCount` + the caller's own rating via a constrained eager load or subselect; assert the query count in a test.
- Seeder: ratings and a few comments (Bulgarian, realistic) on approved tools, from several users; none on pending/rejected tools.
- Tests (at least): every endpoint × role; own-tool rating 403; non-approved tool 422; invisible tool 404 for every endpoint incl. comment routes; validation edges (0, 6, 3.5, "5", empty, whitespace, 1000/1001 chars); upsert keeps one row; average/count/mine correct and `null` with no ratings; `edited` flag; owner cannot edit others' comments; audit row on owner delete without the body; throttle; tool delete cascades; no N+1 on the list.
- `security-reviewer` on the Stage 4a diff.

## Stage 4b: Ratings and comments, frontend
Effort: high. Laravel Boost: off. **Carbon MCP: on.** Start from the "Carbon rules for new UI" section of `docs/carbon-audit.md`; before building each new pattern (rating input, comment list, inline edit, empty state, pagination) check the Carbon guidance for it with the MCP server, then implement it with the project's Tailwind tokens and shadcn/Radix components (no `@carbon/*` packages). The plan must name the Carbon guidance used for each pattern.

**Tool detail page (approved tools only; hidden for pending/rejected):**
- Section „Оценки и коментари“.
- Average: „4,3 от 5 · 12 оценки“ (Bulgarian decimal comma, correct plural: 1 оценка / N оценки), or „Още няма оценки“.
- Own rating: accessible **radio group** of 5 stars („Твоята оценка“), keyboard arrows, visible focus, each option labelled „3 звезди от 5“. Saves on selection with a toast. „Премахни оценката“ as a ghost button when set (it acts, it does not navigate; Carbon audit, `docs/decisions.md` Stage 3b). For the tool's author: no widget, text „Не можеш да оценяваш собствения си инструмент.“
- Comments: textarea „Добави коментар“ with a live counter (`n/1000`), submit „Публикувай“, list with author name, relative date („преди 5 мин.“, absolute date in `title`/`<time datetime>`), „(редактиран)“. Inline edit („Редактирай“ → „Запази“ / „Отказ“), delete with AlertDialog (focus on „Отказ“). Owner sees „Изтрий“ on every comment. Empty state „Още няма коментари. Бъди първият.“ „Покажи още“ (a ghost button, not a link) for pagination.
- Error states: 422 (field errors), 429 („Твърде много коментари. Опитай пак след минута.“), 403/404 via the existing handlers.
- Draft state resets on navigation (Activity keeps hidden pages: same fix pattern as the Day 4 dialogs).

**Catalogue cards and dashboard:** small read-only rating line (star icon + „4,3 (12)“, or nothing when there are no ratings). Text, not colour alone; contrast ≥ 4.5:1.

**Carbon check at the end:** run the same audit as Stage 3a on the new components only and fix must-fix items before the commit.

**Tests:** e2e for rate / change / remove, the author's view, comment add / edit / delete, owner deletes someone else's comment, a pending tool has no section, 375 px layout, axe on the section and the delete dialog. Screenshots in both themes.

## Stage 5: Code review, cleanup, structure (D8, D9)
Effort: high for the inventory, medium for the changes.

**5a. Inventory (read-only, plan mode)** → a list grouped by: dead code (unused components, hooks, routes, controllers, resources, CSS classes, translations), unused dependencies (backend `composer.json`, frontend `package.json`; check with the existing tooling and real imports, no new dev dependencies just for this), commented-out code and stale TODOs, duplicated logic, leftover debug output, config drift (`.env.example` vs real usage, docker-compose services/volumes, two sources of DB credentials), files a reviewer would find confusing, `CLAUDE.md` rules that are outdated.

**5b. Changes:** one commit per group. Behaviour stays the same (D8). Update every reference when something moves (D9). `pint --test`, lint, typecheck, `next build`, backend tests and e2e green at the end.

Single source for DB credentials (P2) belongs here if it is a config-only change.

## Stage 6: E2E in CI (D5)
Effort: high.

- New job `e2e` in `.github/workflows/ci.yml` (plain job name, no matrix): checkout → copy env examples → `docker compose up -d --build` with the same compose files as local dev → wait for health → migrate + seed → run Playwright the same way as locally (the Playwright container/image from Day 3) → upload the HTML report and traces as an artifact **on failure** → `docker compose down -v`.
- Account for the Day 4 gotchas: login throttle (fresh stack per run, keep the run inside the login budget), TOTP replay wait (`.auth/totp-state.json`), `policy` project last.
- `timeout-minutes` set; cache Docker layers or npm where it is simple.
- Not added to the ruleset today (D5). Record in `docs/decisions.md`.
- Done when the job is green on the PR twice in a row.

## Stage 7: Documentation (D6)
Effort: high (it is read by the reviewers). Write from the code, not from memory: every command must be run once while writing.

**`README.md`** (root), in this order:
1. What it is (2–3 sentences), main features, a screenshot or two from the Playwright screenshots.
2. Tech stack with versions (Docker, Next.js + React + TypeScript, Laravel + PHP, MySQL, Redis, Alpine images).
3. Architecture: a Mermaid diagram (browser → Next.js → Laravel API → MySQL/Redis), auth with Sanctum sessions, where each container listens.
4. **Quick start with Docker:** prerequisites (Docker Desktop; Windows: WSL2 and the clock-drift note), clone, env files, `docker compose up`, migrate + seed, URLs and ports, how to stop and reset.
5. **Test users** table (name, email, password, role) + the owner's TOTP dev key `AITOOLSDEVOWNER2` and how to add it to an authenticator app; clear note that these are local-only (seeder refuses elsewhere).
6. **Adding a tool:** UI flow step by step (form fields, categories, tags, images), the approval workflow (non-owner → pending → owner approves/rejects with reason; owner's own tools are approved directly), what each status means and where it is visible. Short API section with the main endpoints.
7. **Roles and permissions:** role list and a permissions matrix (rows: actions such as view catalogue, create tool, edit own/any, delete, review, rate, comment, moderate comments, manage users, reset 2FA, change 2FA policy, view audit log; columns: roles). Generate the matrix from the Policies and middleware, not from memory.
8. **Security:** 2FA (TOTP, recovery codes, owner-controlled policy, reset + break-glass `php artisan user:reset-two-factor {email}`), password confirmation, audit log, visibility rules (hidden = 404), rate limits, caching. Link `SECURITY.md` and `docs/production.md`.
9. **Testing and CI:** backend tests, e2e (how to run, the ~1 min pause between full runs), CI jobs and which are required, branch ruleset.
10. Project structure (top two levels with one line each).
11. Troubleshooting: Sanctum needs Origin (test API from DevTools with `fetch(..., {credentials: 'include'})`), TOTP and clock drift, login throttle, two-browser testing (normal + Incognito), cache keys in Redis DB 1.
12. Documentation index: `docs/specs/` per day, `docs/decisions.md`, `docs/ai-agents.md`, `docs/prompts/`, `docs/carbon-audit.md`.

**`docs/ai-agents.md`:** how the project was built with AI: the daily loop (spec in the morning in a Claude project chat → per stage `/clear`, effort, plan mode, plan review, approve with feedback, verify, CI → evening summary); `CLAUDE.md` and what belongs there; the subagents in `.claude/agents/` (`security-reviewer` on Opus, read-only; `test-runner` on Haiku): purpose, when they run, tool lists per OS (`Bash, PowerShell`), restart after editing, sequential only; MCP servers (Laravel Boost for backend stages, Carbon MCP for UI review) and why they are switched on only per stage; lessons (manual checks find what green tests miss; self-contained prompts; diagnose CI failures read-only first).

**`docs/prompts/`:** copy-paste starter prompts for a development agent, each self-contained:
- `README.md` (index and how to use them)
- `00-session-start.md` (read CLAUDE.md, decisions, latest spec; confirm stack is up; report state before changing anything)
- `feature-stage.md` (template: goal, decisions, acceptance criteria, tests first, plan mode)
- `bugfix.md` (reproduce with a failing test, root cause, minimal fix)
- `ci-failure.md` (read-only diagnosis with `gh run view --log-failed`)
- `security-review.md` (run the agent on a diff, triage findings)
- `ui-review.md` (Carbon MCP compliance check, screenshots, axe)
- `release.md` (end-of-day PR, merge, tag)

**`SECURITY.md`:** supported version, how to report a vulnerability privately (GitHub private vulnerability reporting), what is in scope.

**`docs/production.md`:** `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, HTTPS, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN`/`SANCTUM_STATEFUL_DOMAINS`, HSTS, CSP, CORS origins, secrets outside the repo, `route:cache`/`config:cache`, queue/cache/Redis config, backups, non-root containers and EXIF stripping as known gaps.

**GitHub:** set the repo description and topics with `gh repo edit` (English).

## Stage 8: Final review and walkthrough
**8a. Security review of the whole PR** with `security-reviewer` (Opus). Fix Medium+ findings; Lows go to the backlog with a line each.

**8b. Reviewer walkthrough (manual, by the user, guided by Claude Code):**
- Stop the dev stack first (ports and volumes would clash). Clone the repo into a new folder and follow **only the README**, literally. Every step that needs knowledge not in the README is a README bug.
- Log in as each test user, incl. the owner with the TOTP key in a phone authenticator app.
- Non-owner creates a tool → pending (visible in Профил, not in the catalogue) → owner approves → visible in the catalogue → another user rates and comments → owner deletes a comment → audit log shows it.
- 2FA policy `all` → a user without 2FA is sent to set it up → back to `owner`.
- Mobile (375 px) and dark theme on the new screens; 200 % zoom on the tool page.
- Note every problem; fix, re-run the affected tests, push. Then remove the walkthrough clone and restart the dev stack.

## Stage 9: Merge and tag
- CI green (`backend`, `frontend`, `e2e`), PR checklist done, `gh pr ready` → `gh pr merge --merge --delete-branch` → `git switch main; git pull` → `git tag -a day-5 -m "Day 5: finalisation, ratings and comments, docs"; git push origin day-5` → `git fetch --prune`.

---

## Agents
No new agents. Reuse:
- `security-reviewer` (Opus, read-only): after Stages 2 and 4a, and on the whole PR in 8a.
- `test-runner` (Haiku): full backend and e2e runs; remember the ~1 min pause between full e2e runs (login throttle).

Run them sequentially (one Docker stack, one DB).

## Out of scope today (stays in the backlog)
Passkeys/WebAuthn, EXIF stripping, non-root containers, production Docker setup, audit log retention, admin management of categories, visual regression, Claude Code review in GitHub Actions, the open Priority 3 Lows.
