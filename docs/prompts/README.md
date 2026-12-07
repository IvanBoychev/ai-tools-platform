# Starter prompts for a development agent

Copy-paste prompts for Claude Code (or any coding agent that can read the repository and run shell commands) working on this project. They are the prompts that worked during the five days of the build, cleaned up and made **self-contained**: each one names the files to read, the goal, the constraints, the output expected and how the work is verified, so it works right after `/clear` with no earlier conversation.

Background on the method: [`docs/ai-agents.md`](../ai-agents.md).

## The prompts

| File | Use it to | Mode |
|---|---|---|
| [`00-session-start.md`](00-session-start.md) | begin any session: load the rules, check the stack and the branch, report the state | read-only |
| [`feature-stage.md`](feature-stage.md) | build one stage of a spec (template: goal, decisions, acceptance criteria, tests first) | plan first, then implement |
| [`bugfix.md`](bugfix.md) | fix a bug with a failing test, the root cause and a minimal change | plan first, then implement |
| [`ci-failure.md`](ci-failure.md) | find out why a GitHub Actions run failed | read-only diagnosis |
| [`security-review.md`](security-review.md) | run the read-only `security-reviewer` on a diff and triage the findings | read-only, then fixes |
| [`ui-review.md`](ui-review.md) | check the frontend against the design rules (Carbon principles, axe, screenshots) | read-only audit, then fixes |
| [`release.md`](release.md) | end of a day: PR ready, merge, tag | checklist with confirmations |

## How to use them

1. Start a fresh session in the repository root and run `/clear` (an empty context is the point).
2. Set the effort level the stage needs (`/effort`): low for chores, medium for normal stages, high for authentication, authorization and inventories.
3. Choose the MCP servers with `/mcp`: Laravel Boost **on** for backend work, Carbon MCP **on** only for the UI review. See [`docs/ai-agents.md`](../ai-agents.md#4-mcp-servers-and-why-they-are-switched-per-stage).
4. Paste the block from the prompt file and replace every `<placeholder>`.
5. Where the prompt says "plan only", **read the plan before you approve it**, and approve with concrete feedback. Do not let the agent start editing before the plan is accepted.
6. Check the verify commands yourself at the end; do not rely only on the agent's report.

## Conventions the prompts rely on

- The agent reads [`CLAUDE.md`](../../CLAUDE.md), which holds the rules: English everywhere except Bulgarian UI text, nothing runs on the host except the Playwright tests, one branch per day, one commit per stage, no commits to `main`, no force push.
- The commands in the prompts run from the project root in PowerShell. On bash, the same `docker compose …` commands work unchanged.
- Multi-line text for `git` and `gh` goes through a file (`git commit -F`, `gh pr edit --body-file`), never an inline string.
- Never paste secrets, `.env` contents or real credentials into a prompt.
