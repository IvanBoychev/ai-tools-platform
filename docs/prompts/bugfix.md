# Bugfix

**Use when:** something behaves wrongly and you want a proven, minimal fix instead of a guess.

**Mode:** diagnose and plan first (no edits), then fix after you agree with the root cause.

```text
Bug: <what happens, in one or two sentences>.
Expected: <what should happen>.
How to reproduce: <exact steps, URL, role/user, request and response status; paste the error text or log line>.
Where I saw it: <browser | API | test | CI run <id>>.

Context: AI Tools Platform (Laravel 13 API + Next.js 16, Docker Compose, Windows + PowerShell).
Read first: CLAUDE.md, docs/decisions.md (search it for the feature name; a "bug" is sometimes a decision),
and the code on the path of the bug: <files or routes>.

Work in this order and stop after step 3 for my approval:

1. REPRODUCE. Write a failing test that shows the bug (backend feature test, or a Playwright test for a UI-only bug).
   Run it and show me that it fails for the reason described above, not for another reason.
   If you cannot reproduce it, say so and tell me what you need; do not fix what you cannot see.
2. ROOT CAUSE. Explain why it happens (file:line, the data or state that triggers it). Check whether the
   same flaw exists elsewhere (grep for the pattern) and whether it behaves differently on MySQL than on
   SQLite (local tests use SQLite, CI uses MySQL 8.4).
3. PLAN THE FIX. The smallest change that removes the root cause. Say what you will NOT change.
   Say whether any rule from docs/decisions.md changes (then it needs a new entry).

After I approve:
4. FIX. Only the change from step 3. No refactoring, no renames, no unrelated cleanup.
5. VERIFY. The new test passes; run the whole backend suite (docker compose exec backend php artisan test --compact),
   pint --test, and for UI changes lint, typecheck and the affected Playwright files.
6. DOCUMENT. If the bug taught something (a gotcha, a rule), add a line to docs/decisions.md or the "Gotchas" in CLAUDE.md.
7. COMMIT. git status and git diff --stat first; one commit "fix(<scope>): <summary>" (English), message through git commit -F;
   push the branch. Report the commit hash and the test counts.

Rules: the frontend reacts to HTTP status and `code`, never to message text. Never weaken or delete an existing test to make
it pass; if a test is wrong, tell me why before changing it.
```

**Check yourself:** the regression test fails without the fix (ask the agent to show it, e.g. by stashing the fix) and passes with it.
