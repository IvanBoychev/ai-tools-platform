# Release (end of day: PR, merge, tag)

**Use when:** a day's branch (`feat/day-N-<topic>`) is finished and you want it merged into `main` and tagged.

**Mode:** a checklist with confirmations. The agent does the reads and prepares everything, but **asks you before every outward-facing step** (marking ready, merging, pushing a tag). It never merges on its own.

```text
Prepare the release of branch <feat/day-N-topic> as day <N>. Do each step in order, report the result of each, and
STOP and ask me before steps 6, 7 and 8. Never push to main, never force-push, never skip hooks.

Context: AI Tools Platform. `main` is protected: a pull request, green required checks (`backend`, `frontend`) and a merge commit.
Read first: CLAUDE.md ("Git" section), docs/specs/<day-file>.md (the last stage and "Out of scope"), .github/pull_request_template.md.

1. STATE. git switch <branch> ; git status --short (must be clean) ; git fetch ; git log --oneline main..HEAD. Report the commit count and
   whether the branch is behind main (if it is, tell me; do not merge or rebase yet).
2. LOCAL CHECKS. docker compose exec backend php artisan test --compact ; docker compose exec backend vendor/bin/pint --test ;
   docker compose exec frontend npm run lint ; docker compose exec frontend npm run typecheck ; the Playwright suite from the e2e folder
   (full run, `npx playwright test`; if a previous full run was less than a minute ago, wait). Report the counts.
3. DOCS. CLAUDE.md "Status" matches the code; docs/decisions.md has an entry for every stage; README.md and e2e/README.md numbers
   (tests, commands) are still true; every relative link in the changed .md files resolves. List anything stale.
4. SECURITY. Has `security-reviewer` run on the whole PR (main...HEAD)? If not, say so and stop here until it has (see security-review.md).
5. PR. gh pr view --json number,title,isDraft,body,statusCheckRollup. Make sure the body follows the template and every finished stage is
   ticked (edit through a file: gh pr edit <n> --body-file <file>; verify with gh pr view <n> --json body). Report the check results.
6. ASK ME to mark the PR ready. Then: gh pr ready <n> and wait for the required checks: gh pr checks <n> --watch.
7. ASK ME to merge. Then: gh pr merge <n> --merge --delete-branch   (a MERGE COMMIT keeps the stage commits).
8. TAG. git switch main ; git pull ; ASK ME, then: git tag -a day-<N> -m "Day <N>: <summary>" ; git push origin day-<N> ; git fetch --prune.
9. REPORT: the merge commit, the tag, the final check status, and the backlog items that remain (from docs/decisions.md).

If any step fails, stop, show the exact error, and propose what to do. Do not try several fixes in a row.
```

**Check yourself:** `git log --oneline -3` on `main` shows the merge commit; `git tag` lists `day-<N>`; the branch is gone locally and on GitHub.
