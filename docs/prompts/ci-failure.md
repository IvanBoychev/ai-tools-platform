# CI failure

**Use when:** a GitHub Actions run (`backend` or `frontend` job) failed on a pull request or on `main`.

**Mode:** **read-only diagnosis first.** The agent reads the log and reports a cause and a proposed fix; it edits nothing until you approve.

```text
A CI run failed. Diagnose it read-only; do NOT edit files, push, re-run the workflow or change any setting yet.

Run: <run id or URL>   (if I did not give one: gh run list --branch <branch> --limit 5, take the latest failed run).
Repository workflow: .github/workflows/ci.yml (jobs `backend`: PHP 8.4 + MySQL 8.4 + Redis 8, `pint --test`, `php artisan test`;
`frontend`: Node 24, `npm ci`, lint, typecheck, `next build`).

Steps:
1. gh run view <id> --json status,conclusion,jobs   and then   gh run view <id> --log-failed
   Read the failing step's output to the actual error, not just the last line.
2. Say which job and step failed, and quote the first real error (test name and assertion, or the command and its message).
3. Classify the cause, with evidence from the log and the code:
   - a real bug in the change (name the file and line)
   - MySQL vs SQLite difference (local tests use SQLite, CI uses MySQL): key order of JSON columns, string-to-number comparison
     ('1abc' = 1), case sensitivity, ONLY_FULL_GROUP_BY, a missing CHECK or index
   - environment: a missing env var, PHP extension or service not healthy, a dependency version, a cache
   - formatting: pint --test (run `docker compose exec backend vendor/bin/pint --test` locally to see the files)
   - flaky: the same test passed in the previous run of the same commit
   - something else (say what)
4. Try to reproduce locally with the narrowest command (docker compose exec backend php artisan test --compact --filter=<name>;
   for MySQL-only issues use a scratch database as described in docs/decisions.md Stage 2b / 4a). Report whether it reproduced.
5. Propose the smallest fix and the commands that prove it. Say what could still fail in CI after the fix.

Output: cause (2-4 lines), evidence (the quoted lines), proposed fix, verify commands. Then stop and wait for my decision.

Rules after I approve: fix only that cause; run the narrow test and then the whole suite locally; one commit
"fix(ci): <summary>" through git commit -F; push; then watch the new run with gh run watch <id> and report the result.
Never skip hooks, never disable or delete a failing test to get green, never rewrite pushed history.
```

**Check yourself:** the agent quotes real log lines, not paraphrases, and says what it could not verify.
