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
