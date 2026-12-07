# Feature stage

**Use when:** you build one stage of a day's spec (a feature or a slice of it).

**Mode:** plan first (plan mode, no edits), then implement after you approve the plan.

**Before you paste:** `/clear`, set `/effort`, switch MCP servers (Laravel Boost on for backend, off for pure frontend), be on the day's branch with a clean `git status`.

## Step 1: the plan

```text
Stage <N>: <short title>. Plan only; do not edit any file yet.

Context: AI Tools Platform (Laravel 13 API + Next.js 16, Docker Compose, Windows + PowerShell).
Read first: CLAUDE.md, backend/CLAUDE.md (if the stage touches the backend), docs/decisions.md,
docs/specs/<day-file>.md (the "Decisions" and "Stage <N>" sections), and the code the stage touches:
<list the folders or files, e.g. backend/app/Http/Controllers/ToolController.php, frontend/app/tools/>.

Goal: <one or two sentences: what a user can do after this stage that they could not before>.

Decisions that apply (from the spec; do not re-open them): <D3, D4 ... with one line each>.

Acceptance criteria:
- <observable behaviour 1, e.g. "PUT /api/tools/{tool}/rating returns 200 with {average, count, mine}">
- <observable behaviour 2>
- <what must NOT happen, e.g. "a hidden tool is a 404 for every new route">

Constraints:
- Follow the existing patterns (look at a sibling file before inventing a structure). Reuse existing helpers and policies.
- Nothing runs on the host; use `docker compose exec backend|frontend ...`. (Only e2e/ uses npm on the host.)
- Authorization through policies and route middleware; every new authenticated API route goes inside the `two-factor.required` group.
- UI text in Bulgarian; code, comments, docs and commits in English.
- Semantic design tokens only in the frontend (no hex, no palette colours outside globals.css).
- Do not change docker-compose.yml, a Dockerfile or dependencies without telling me why first.

Tests first: list the tests you will write BEFORE the code (backend feature tests per route x role,
validation edges, the 404/403/422 cases; Playwright e2e and an axe scan for UI), and which existing tests
you expect to change and why.

The plan must contain:
1. the files you will create or change, in order, one line each
2. the tests, by name
3. risks and open questions (anything you would otherwise guess)
4. the exact verify commands and the expected result of each
5. what you will update in the docs (CLAUDE.md status, docs/decisions.md entry, e2e/README.md)

Stop after the plan.
```

## Step 2: after you approved the plan (with feedback)

```text
Plan approved with these changes: <your feedback, numbered>. Implement it now.

Rules while implementing:
- Write the tests first and show them failing for the right reason, then make them pass.
- Small steps; after each, run the narrowest relevant test and tell me the result.
- If something in the plan turns out wrong, stop and tell me; do not silently change the design.
- When done, run: docker compose exec backend php artisan test --compact ; docker compose exec backend vendor/bin/pint --test ;
  docker compose exec frontend npm run lint ; docker compose exec frontend npm run typecheck
  (and the Playwright files for this stage from the e2e/ folder, if the UI changed).
- Update CLAUDE.md (status), docs/decisions.md (what you decided and rejected, with reasons) and any other doc this stage makes stale.
- Run git status and git diff --stat, stage only the files of this stage (no .env*, no e2e/.auth, no screenshots, no storage/),
  and make ONE commit: "<type>(<scope>): <summary>" (Conventional Commits, English), message written to a file and passed with git commit -F.
- Push the branch. Do not touch main. Then report: the commit hash, the test counts, and anything left for the backlog.
```

**Check yourself:** the verify commands from the plan pass on your machine; the PR checklist item for the stage is ticked; CI is green.
