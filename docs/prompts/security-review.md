# Security review

**Use when:** after a stage that touches authentication, authorization, the admin area, caching, uploads or anything that handles user-written text, and once more on the whole pull request before it is marked ready.

**Mode:** a read-only reviewer (`.claude/agents/security-reviewer.md`, Opus) reports; the **main session** fixes. The reviewer never edits.

**Before you paste:** the Docker stack is up (the reviewer reads `route:list`), the work is committed or at least saved in the working tree, and you restarted Claude Code if you edited the agent file.

```text
Run the `security-reviewer` subagent on <the diff: "main...HEAD" for the whole PR | "the uncommitted working tree" | "<commit>..HEAD" for one stage>.

Tell it, in its prompt:
- what changed and why, in 3-5 lines: <the stage's goal and the routes, policies, middleware, tables or UI it adds>;
- which intended rules to judge against: docs/decisions.md (the entries for this stage) and docs/specs/<day-file>.md;
- anything you want checked in particular: <e.g. "every new route is inside the two-factor.required group", "a hidden tool is a 404
  on every new route", "no free text reaches the page as HTML", "audit rows hold ids only">;
- that it must stay read-only, quote file:line, and give a concrete attack scenario for every finding.

When it reports, DO NOT fix anything yet. Triage each finding yourself:
1. Read the code it points at and say whether the finding is correct (CONFIRMED / PLAUSIBLE / WRONG, with the reason).
2. Rank by real impact in THIS application (who could do what to whom), not by the reviewer's label.
3. For each: fix now (High and Medium always), fix now because it is cheap, or backlog (Low, with a one-line reason).
4. Present the table to me: finding | verdict | impact | decision | proposed change. Stop and wait for my approval.

After I approve:
- Write a failing test for every finding you fix, then the fix. Prefer closing the whole class of the flaw (a shared check, a route-table test)
  over patching one call site.
- Record in docs/decisions.md: the review (scope, "no High, no Medium, N Low" or the list), each fix, each accepted risk with the
  reason, and each backlog item. Do not copy the reviewer's text verbatim; write what a later reader needs.
- Run the whole backend suite, pint --test, and the affected Playwright files; one commit "fix(security): <summary>" through git commit -F; push.
- Report: counts per severity, what was fixed, what went to the backlog, the commit hash.
```

**Check yourself:** every fixed finding has a test that fails without the fix; Lows that were not fixed have a backlog line in `docs/decisions.md`.
