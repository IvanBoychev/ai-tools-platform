# 00. Session start

**Use when:** you open a new session (after `/clear`, a new day, or a new machine) and want the agent to load the project rules and tell you the true state before it changes anything.

**Mode:** read-only. Nothing is edited, committed or restarted.

```text
You are working on the AI Tools Platform (Laravel 13 API + Next.js 16, Docker Compose, Windows + PowerShell).
This is a new session: you know nothing about earlier conversations. Do NOT change any file, commit,
push or restart a container in this step.

1. Read, in this order:
   - CLAUDE.md (root) and backend/CLAUDE.md: rules, commands, gotchas, one-line decisions
   - docs/decisions.md (at least the last day's section and the backlog)
   - the latest spec in docs/specs/ (highest day number), especially the stage list and "Out of scope"
   - README.md only if you need the quick start or the permissions matrix
2. Check the real state with read-only commands:
   - git branch --show-current ; git status --short ; git log --oneline -8
   - docker compose ps   (are mysql and redis healthy? is every service Up?)
   - gh pr list --head <current branch> --json number,title,isDraft   (if gh is available)
3. Report in at most 15 lines:
   - the branch, whether the working tree is clean, the last commit
   - which stage of the latest spec is done and which is next (from CLAUDE.md "Status" and the spec; say so if they disagree)
   - whether the Docker stack is up and healthy
   - anything that looks wrong (uncommitted files, a stale branch, a failing check, a doc that contradicts the code)
   - the working rules you will follow that matter for the next task (language, host-vs-container, git rules)
4. Then stop and wait. Do not start the next stage until I tell you which one.

If a file I named does not exist, say so instead of guessing its content.
```

**Check yourself:** the reported branch and status match `git status`; the "next stage" matches your plan for the day.
