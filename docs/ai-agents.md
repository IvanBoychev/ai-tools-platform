# How this project was built with AI

The platform was built over five days by **one developer working with Claude**: the product decisions, the reviews and the verification were the developer's; most of the code, tests and documentation were written by an AI coding agent (Claude Code) under a written spec. This page describes the working method so that it can be repeated, and what did and did not work.

Related: the starter prompts in [`docs/prompts/`](prompts/README.md), the rules the agent reads on every session in [`CLAUDE.md`](../CLAUDE.md), and the day-by-day specs in [`docs/specs/`](specs/).

## 1. The daily loop

Two Claude surfaces with different jobs:

| Surface | Job |
|---|---|
| **Claude project chat** (claude.ai) | Writes the **morning spec** and its decisions; **reviews the plans of the risky stages** (auth, 2FA, authorization, the ratings and comments backend) before they are approved; writes the **evening summary**. It never touches the code. |
| **Claude Code** (CLI in the repository) | Does the **implementation**: reads the repo, plans, edits, runs tests in the Docker stack, commits. |

A day looks like this:

1. **Morning, chat:** the spec for the day (`docs/specs/day-N-*.md`): goal, numbered decisions (D1, D2, …), stages with an effort level and which MCP servers are on, tests to write, what is out of scope.
2. **Per stage, in Claude Code:**
   1. `/clear` so the stage starts with an empty context. Everything the agent needs must be in the repo (`CLAUDE.md`, the spec, `docs/decisions.md`) or in the prompt, which is why the prompts are self-contained.
   2. `/effort` set to what the stage needs (low for branch and docs chores, high for auth flows and inventories).
   3. **Plan mode first.** The agent reads the code and answers with a plan only: files, order, tests, risks. No edits.
   4. **Plan review.** The developer reads it; for risky stages the plan also goes to the project chat for a second opinion. The plan is approved *with feedback* ("approve with two changes: …"), not just approved.
   5. **Implementation**, tests first for bugs (a failing test that reproduces the bug before the fix).
   6. **Verify:** every step ends with a command and its expected result, run by the agent and then checked by the developer (tests, `route:list`, the browser).
   7. **One commit per stage** (Conventional Commits), push, tick the stage in the draft PR; CI must be green.
3. **Evening, chat:** a summary of what was done, what was found and what goes to the backlog.

Rules that made the loop work (they are in `CLAUDE.md` so the agent follows them without being told):

- **Never commit to `main`**; one branch per day, one commit per stage, `git status` and `git diff --stat` before every commit, no blind `git add -A`, no force push.
- **Small steps with a verify command** after each.
- **Update the docs in the same stage as the code** (`CLAUDE.md` status, `docs/decisions.md`).
- **No `php`, `composer`, `npm` or `node` on the host**: everything runs through `docker compose exec`. (The single documented exception is the Playwright e2e suite.)

## 2. `CLAUDE.md`: what belongs there

[`CLAUDE.md`](../CLAUDE.md) is loaded into every Claude Code session, so it is the cheapest place for rules that must never be forgotten and the most expensive place for text that is read rarely. What went in:

- **Status** (which day and stage is done) and **how to run things** (ports, commands, the host-versus-container rule).
- **Working rules** (language: English everywhere except Bulgarian UI text; the API's JSON shape; git rules).
- **Gotchas** that cost time once (Windows paths with spaces, line endings, MySQL reordering JSON keys, multi-line text for `gh` and `git` through files).
- **One-line decisions** with a link to the reasoning.

What did *not* go in: long explanations, history and test lists. Those live in `docs/` (`decisions.md`, `architecture/`, `specs/`) and `CLAUDE.md` links to them. The rule "update this file when the code changes" keeps it honest.

`backend/CLAUDE.md` and `frontend/CLAUDE.md` add folder-specific rules (the backend one carries the Laravel Boost guidelines and the "run it through the container" override). `AGENTS.md` files point other agents to the same rules.

## 3. Subagents (`.claude/agents/`)

| Agent | Model | Tools | Purpose |
|---|---|---|---|
| `security-reviewer` | Opus | `Read, Grep, Glob, Bash, PowerShell` | Read-only security review of `main...HEAD`. Checks authorization and IDOR, hidden-tool leaks, the 2FA allowlist, mass assignment, audit completeness, cache keys, CORS/CSRF changes, secrets, frontend XSS sinks. Reports High / Medium / Low with file, line, an attack scenario and a fix. **Never edits.** |
| `test-runner` | Haiku | `Bash, PowerShell` | Runs the backend suite or the Playwright suite and returns only counts and the failures (name, `file:line`, the message). Keeps thousands of lines of test output out of the main session. Never fixes anything; reruns a suspected flaky test once. |

How they were used:

- **`security-reviewer`** after every auth, authorization or admin stage (Day 4 Stages 2 and 3a, Day 5 Stages 2 and 4a) and on the whole pull request before it is marked ready. The **main session fixes the findings**; the reviewer is deliberately unable to. Findings were triaged, not applied blindly: Medium and above are fixed in the same stage, Lows are either fixed with a test or recorded in the backlog with a line each ([`docs/decisions.md`](decisions.md) lists them per stage).
- **`test-runner`** for full runs (about 1015 backend tests, about 150 browser tests).
- **Sequential only.** There is one Docker stack and one database, and stages depend on each other, so no parallel agents or worktrees.

Practical notes:

- The `tools:` list differs per operating system. This project runs on Windows, hence `Bash, PowerShell`; on macOS or Linux, `Bash` is enough. The agents are written to work with whichever shell they get and to avoid `&&` (Windows PowerShell 5.1).
- **Restart Claude Code after editing an agent file**; agents are read at start-up.
- The reviewer's prompt names what to read first (the latest spec and `docs/decisions.md`) so it judges the code against the *intended* rules, not generic ones.

## 4. MCP servers, and why they are switched per stage

| Server | Used for | On in |
|---|---|---|
| **Laravel Boost** (`.mcp.json`, started with `docker compose exec -T backend php artisan boost:mcp`) | Database schema and read-only queries, the route list, version-specific Laravel docs search, last error and log entries. | Backend stages |
| **Carbon MCP** (IBM's Carbon Design System server; added once per developer with the `claude mcp add …` command from Carbon's onboarding page, sign-in with an IBMid) | Searching Carbon's documentation for guidance, and a `code_audit` rule engine. Used to check the UI against the principles of the design system. | UI review stages only (Day 5 Stages 3 and 4b) |

Each stage in the specs states "Laravel Boost: on/off" and "Carbon MCP: on/off". Switching them per stage (`/mcp`) keeps the tool list and the tool output out of the context of stages that do not need them, and keeps each stage's reach small. There are also concrete reasons for Carbon:

- `code_audit` **sends the submitted source code to IBM's server**. Only frontend files were allowed to go (and in the end exactly one calibration file did), never `.env`, config or backend code.
- The project uses Carbon as a **source of principles and tokens**, not as a dependency: **no `@carbon/*` packages and no generated Carbon React components**. Carbon's agent skill that generates such code was deliberately not installed, because it would trigger on its own.

Setup notes, limits and the full list of what the server could and could not do: [`docs/carbon-audit.md`](carbon-audit.md) section 9; Laravel Boost: [`docs/setup/laravel-boost.md`](setup/laravel-boost.md).

## 5. What `code_audit` could not do

Measured during the Day 5 Carbon audit ([`docs/carbon-audit.md`](carbon-audit.md) section 9):

- It is a small **static AST rule engine** (30 rules, a few milliseconds). It cannot compute **contrast or computed styles**. On `components/ui/button.tsx`, whose focus ring the audit had measured at 1.48–1.62:1 against its background, it reported **0 findings**. Its advice also assumes Carbon packages are installed.
- `docs_search` was useful, but many chunks were **heading-only** (the bodies of tables and lists did not seem to be indexed): the type scale, spacing and theme values, modal focus handling, radio keyboard rules and toast rules could not be read from it. There is no token export and no rating component.
- So the audit's findings came from **code reading, measurement (real contrast ratios) and probes in the browser (axe)**; the MCP server supplied the principles to compare against. Values the server could not confirm stay marked *(unverified)* in the report.

The planned batch `code_audit` call was therefore not made.

## 6. Lessons

1. **Manual checks and full runs found what green tests missed.** Some examples from the record:
   - The first full browser run after the ratings and comments UI found a **422 console error** that none of the new feedback tests had triggered: after an author's edit an approved tool is pending again, and a section that asked for comments at that moment was refused (Stage 4b, [`decisions.md`](decisions.md)).
   - The Carbon audit measured the **focus ring of filled buttons at 1.48–1.62:1** by hand, which no existing test checked, and found that the user menu failed axe only once it was opened (the overlays had never been scanned).
   - `/api/comments/1abc` reached comment 1 **on MySQL** (`id = '1abc'` is the number 1 there) while SQLite, which the local tests use, did not. Only the MySQL run in CI or a security review shows this kind of bug; the fix was a digits-only binding.
   - MySQL reorders the keys of JSON columns, so `assertSame` on decoded metadata passed locally on SQLite and failed only in CI.
2. **Write prompts that stand alone.** After `/clear` the agent knows nothing, so a prompt names the files to read, the goal, the constraints, what *not* to do, the output expected ("plan only first") and how it will be verified. A prompt that depends on "what we discussed earlier" fails. See [`docs/prompts/`](prompts/README.md).
3. **Plan first, and review the plan.** A plan review costs minutes; a wrong implementation costs much more. Real examples of a plan review changing the result: the separate, more generous limiter for comment edits (30 per minute) was added when the Stage 4a plan was approved, because an unthrottled `PATCH` is a free write loop on a table every user can fill; and the rating throttle was decided at the Stage 4b plan after the security review flagged it ([`decisions.md`](decisions.md)).
4. **Tests before fixes for bugs.** A failing test that reproduces the bug proves the fix and keeps it fixed. The two 500s of Day 5 Stage 2 were fixed this way.
5. **A read-only reviewer is worth more than a clever one.** `security-reviewer` found real issues in code the author considered done (for example, in Stage 2b a 422 that confirmed that a tag exists even when it sits only on hidden tools), and it could not "fix" them on its own, so every change went through a decision.
6. **Diagnose CI failures read-only first.** Read the log (`gh run view <id> --log-failed`), find the root cause, compare with what passes locally (SQLite versus MySQL, PHP extensions, env), propose the fix, and only then edit. Retrying or changing code before reading the log wastes runs.
7. **Record decisions where the next session will find them.** Anything non-obvious (why a limiter exists, why a table has `nullOnDelete`, what was rejected) goes into `docs/decisions.md` in the same stage. The agent reads it at the start of the next one.
8. **Environment gotchas deserve a line in `CLAUDE.md`.** For example, inline multi-line text for `gh pr edit --body` lost all newlines in PowerShell once; since then such text goes through a file (`--body-file`, `git commit -F`).
9. **Keep scope small and the backlog honest.** Work that did not fit the budget (e2e in CI, Day 5 Stage 6) was moved to the backlog **explicitly and documented**, not silently dropped.
