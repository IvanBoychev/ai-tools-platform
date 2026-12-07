# UI review

**Use when:** you want the frontend (or one new screen) checked against the project's design rules and for accessibility, then fixed in small commits.

**Mode:** a read-only audit first (plan mode), then fixes after you approve the list.

**Before you paste:** `/clear`, effort high for a whole-frontend audit and medium for one screen. Switch **Carbon MCP on** with `/mcp` (set up once: `claude mcp add …` from Carbon's onboarding page, IBMid sign-in); switch Laravel Boost off. The stack is up and seeded.

```text
UI review of <the whole frontend | the screen <route> | the components <list>>. Audit only; do not edit any file yet.

Context: AI Tools Platform. The design system is Carbon-style, built on Tailwind and shadcn primitives. Carbon is a SOURCE OF
PRINCIPLES AND TOKENS, not a dependency: never add @carbon/* packages and never generate Carbon React components.
Read first: CLAUDE.md (the "UI rules" and "Focus and links" decisions), docs/specs/day-3-ui.md ("Design system"),
docs/carbon-audit.md (especially section 2 "Intentional deviations" and section 8 "Carbon rules for new UI"),
frontend/app/globals.css (all tokens), and the code under review.

Intentional deviations listed in docs/decisions.md are NOT findings (brand colours, Plex Sans on Tailwind, role tags,
14 px field label, sheet navigation, ...). Do not report them.

Check, with evidence:
1. Tokens: semantic tokens only (bg-layer, text-text-primary, ...); no hex and no Tailwind palette colours outside globals.css;
   spacing, type scale, motion and square corners as in the spec.
2. Colour contrast: measure it (text 4.5:1, UI components and focus 3:1) in LIGHT and DARK; give the numbers, not "looks fine".
3. Keyboard: tab order, visible focus on every control, focus return after closing a dialog, menu or sheet, Esc behaviour,
   no keyboard trap; actions are buttons, navigation is links; at most one primary button per view.
4. Screen reader: names and roles, heading order (h1 then h2 ...), live regions for status and errors, labels on every field,
   toasts end with a period and never take focus on their own (reachable with Alt+T).
5. Overlays: user menu, mobile sheet, every dialog and alertdialog, toasts: open each and scan it.
6. Responsive: 375 px and 1280 px, 200 % zoom; no horizontal scroll, no overlapping text.
7. Carbon guidance: for each pattern in the screen, look up the matching Carbon guidance with the MCP server (docs_search; say when a
   chunk is heading-only or missing). Note what the server could not tell you and mark such values (unverified).

Tools: the Playwright suite in e2e/ (run from the e2e folder on the host: `npx playwright test tests/a11y.spec.ts tests/a11y-overlays.spec.ts`;
wait a minute between full runs because of the login limit), `npm run screenshots` for before/after pictures, and your own
measurements in the browser.

Output: a ranked report (must-fix = accessibility or a clear inconsistency; should-fix; won't-fix with the reason), each item with
file:line, the Carbon or WCAG reference, the measured value, and the proposed change with an effort estimate (S/M/L).
Add a section "Carbon rules for new UI" if this review defines patterns later work must follow. Stop and wait for me.

After I approve the list:
- Fix in small commits, one group per commit ("fix(ui): ..."). Update screenshots deliberately: review each changed image,
  never blanket-update.
- Add or extend an e2e/axe test for each overlay or state you fixed.
- Run: docker compose exec frontend npm run lint ; docker compose exec frontend npm run typecheck ; the affected Playwright files; then one full run.
- Record the result in docs/carbon-audit.md (what was fixed, what was accepted and why) and the decisions in docs/decisions.md.
- Turn the Carbon MCP off again when you are done.
```

**Check yourself:** every contrast claim has a number; every fixed overlay has an axe test in light and dark; no `@carbon/*` in `package.json`.
