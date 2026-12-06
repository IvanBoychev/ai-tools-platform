# Carbon compliance audit (Day 5, Stage 3a)

Read-only audit of the whole frontend against IBM Carbon guidance, done with the Carbon MCP server. Spec: `docs/specs/day-5-finalization.md` (D7, Stage 3). Fixes are Stage 3b.

**Scope.** `frontend/app/globals.css` tokens, `frontend/components/ui/*`, `frontend/app/ui/*`, every page and route, and the overlays axe did not cover (user menu, mobile sheet, all dialogs, toasts, unknown URL). Date 2026-12-06, commit `3919df5`. Baseline before the audit: full Playwright run 84/84 green.
**Rules of the audit.** No `@carbon/*`, no generated Carbon code (D7). Intentional deviations (SoftArt colours, IBM Plex Sans on Tailwind/shadcn, Day 3 spec, `docs/decisions.md`) are *won't-fix*, except where they break accessibility: intent never excuses a failing contrast.
**How findings were made.** Code reading of every file in scope; static greps for rule breaks; WCAG contrast computed for every token pair (script, scratchpad); a throwaway Playwright + axe probe on 8 overlays/pages in light and dark (owner session, no logins, nothing committed); Carbon guidance from 34 `docs_search` calls. **Carbon values the MCP could not return are marked *(unverified)*** (see section 8).

## 1. Summary

| Rank | Count | Items |
|---|---|---|
| **Must-fix** (accessibility or clear inconsistency) | **7** | M1 focus on filled buttons, M2 focus on hover surfaces, M3 inline links, M4 user menu axe, M5 English 404, M6 login eyebrow, M7 ghost hover contrast |
| **Should-fix** | **11** | S1 sheet focus, S2 toasts, S3 mono font, S4 type tracking, S5 overlay token, S6 shell hover, S7 heading order, S8 nested tile, S9 error boundary, S10 spacing, S11 record deviations |
| **Won't-fix** (with reason) | **8** | W1–W8 |
| Candidates, not verified | 3 | C1, C2, C3 |

Overlay axe results: sheet, category dialog, password dialog, two alertdialogs, toast, edit page: **0 violations** in light and dark. User menu: **1 serious + 3 moderate** (M4). Initial focus and Esc focus-return work everywhere except the sheet's initial focus (S1).

Sizes used below: **S** ≤ 30 min, **M** 1–2 h, **L** > 2 h (including screenshot review and tests).

## 2. Intentional deviations (not findings)

| Area | Ours | Carbon | Recorded in |
|---|---|---|---|
| Brand colours | `interactive` #0E6FA3, `link`, `focus` #1494D2, `shell` #113B60 | blue 60 / `$focus` blue | Day 3 spec "Colour tokens" |
| Font | IBM Plex Sans via `next/font` (300/400/600), Tailwind + shadcn | `@carbon/*` + Plex | D7, decisions (Day 3) |
| Role tag colours | text palette step 80, dark = inverted | tag step 70 text / step 20 bg ([tag colour](https://carbondesignsystem.com/building-blocks/core/components/tag/specifications/#interactive-state-color)) | Day 3 spec "Role tags" (contrast ≥ 8:1) |
| Field label | 14 px `text-secondary` above the field | label-01 12 px *(unverified)* | Day 3 spec "Fields" |
| Buttons | 40/48 px, secondary transparent | 40/48 default, `$focus-inset` on focus | Day 3 spec "Buttons" |
| Dashboard greeting | 32/40, weight 300 | heading-05 weight 400 *(unverified)* | Day 3 spec "Typography" |
| Mobile navigation | Sheet (modal) from a menu button | UI shell side nav | Day 3 Stage 2 |
| Tile/layer model | `layer` panels, no shadows, square corners | layering model | Day 3 spec "Carbon rules" |

## 3. Must-fix

| ID | Where | Carbon / standard | Finding | Change | Size |
|---|---|---|---|---|---|
| **M1** | `globals.css:272` (`focus-ring`), `button.tsx:12` | [Button spec: focus = `$focus` + `$focus-inset`](https://carbondesignsystem.com/building-blocks/core/components/button/specifications/#danger-primary-button-interactive-state-color); [Color: focus ≥ 3:1, `$focus-inset`](https://carbondesignsystem.com/building-blocks/foundations/color/overview/#selected); WCAG 1.4.11 | Focus ring #1494D2 on a primary (#0E6FA3) or danger (#DA1E28) fill is **1.62:1 / 1.48:1**, both themes. Screenshot confirms: a faint lighter edge. | Add `--focus-inset` (light #FFFFFF: 5.5 on primary, 5.0 on danger, 3.39 against `--focus`; dark #161616: 3.29 on primary, 3.62 on danger, 5.34 against `--focus`) and draw it inside the ring on `primary`, `danger`, `dangerGhost:hover`. | M |
| **M2** | `globals.css:46`, `dropdown-menu.tsx:75,97,141,227`, header/nav focus | same | Light `--focus` #1494D2 on `layer-hover` (every focused menu item, hovered ghost/tile) is **2.77:1** (< 3). | Light `--focus` → #0E6FA3 (4.49 on `layer-hover`, 5.0 page, 5.5 layer); dark unchanged (3.4–5.3). It is 2.1:1 on the shell, so add `--focus-on-shell` #FFFFFF (11.55) for header links, user menu trigger, menu button. | M |
| **M3** | `review-banner.tsx:102`, `tools-browser.tsx:265` | [Link a11y: contrast](https://carbondesignsystem.com/building-blocks/core/components/link/accessibility/#link) *(heading only)*; WCAG 1.4.1 (A) | Links **inside a sentence** have no underline at rest; link vs surrounding text is **1.42:1** (needs 3:1 or an underline). | Underline inline links (`underline underline-offset-2`); standalone links keep underline on hover. | S |
| **M4** | `user-menu.tsx:27` | axe `aria-hidden-focus` (serious), WCAG 4.1.2 | With the user menu open, axe reports **serious `aria-hidden-focus` ×3** (skip link, `header`, `main`: Radix's modal menu sets `aria-hidden` on them, they stay focusable) + moderate `region`, `landmark-one-main`, `page-has-heading-one`. Same in dark. The existing e2e gate (serious/critical) would fail on it. | `modal={false}` on this `DropdownMenu` (a menu is a non-modal popover); re-scan. | S |
| **M5** | no `app/not-found.tsx` | [Empty states / error management](https://carbondesignsystem.com/building-blocks/core/patterns/empty-states/); Day 3 copy rules | An unknown URL shows Next's default page: **English** „404 This page could not be found.“, white, unstyled (screenshot), inside a Bulgarian app. | Add `app/not-found.tsx`: `h1` + text + secondary button „Към таблото“, tokens only, Bulgarian; e2e + axe light/dark. | S |
| **M6** | `login/page.tsx:17` | Day 3 rule "no eyebrow labels above headings" | `<p>AI инструменти</p>` above the „Вход“ `h1` repeats the top-bar brand. | Remove it. | S |
| **M7** | `globals.css:45` (`--link` light), `button.tsx:20` | WCAG 1.4.3 | `ghost` button hover: `text-link` #0E6FA3 on `layer-hover` #E8E8E8 is **4.49:1** (< 4.5). | Light `--link` #0D6A9B (4.83 on `layer-hover`, 5.91 on layer). | S |

## 4. Should-fix

| ID | Where | Carbon reference | Finding | Change | Size |
|---|---|---|---|---|---|
| **S1** | `mobile-nav.tsx:60`, `sheet.tsx:61` | [Modal: focus handling](https://carbondesignsystem.com/building-blocks/core/components/modal/accessibility/#modal) *(TOC only)* | Probe: on open, focus lands on the **theme radio** at the bottom (Radix skips links when choosing the first focusable), not on the first nav link. Esc returns focus to „Меню“ correctly. | `onOpenAutoFocus` → focus the first nav link (or the close button). | S |
| **S2** | `sonner.tsx:18`, `review-actions.tsx:142`, `settings-form.tsx:87`, `users-list.tsx:132`, `recovery-codes.tsx:49` | [Notification: toast](https://carbondesignsystem.com/building-blocks/core/components/notification/guidelines/#notification) *(placement/dismissal bodies not returned: verify by hand)* | Probe: live region exists (`polite`) but its name is English „Notifications alt+T“; no close button; auto-dismiss ≈ 4.3 s, also for the error toast that carries an instruction („Маркирай кодовете…“); position bottom-right; 3 toasts lack the final period the copy rules use. | `containerAriaLabel="Известия"`; `closeButton`; error toasts with `duration: Infinity`; add the periods; check placement against Carbon by hand. | S |
| **S3** | `globals.css:331-345`, `tool-form.tsx:392,407`, `recovery-codes.tsx:84`, `enable-two-factor.tsx:130` | [Typography: mono font stack](https://carbondesignsystem.com/building-blocks/foundations/typography/overview/#typography) *(TOC only)* | Markdown `code`/`pre` have **no monospace** (render in Plex Sans); `font-mono` elsewhere is the system stack, not Plex Mono. | `next/font` IBM Plex Mono 400, `--font-mono`, use in `.markdown code/pre` and `font-mono`. | M |
| **S4** | `globals.css:239-257` | Type tokens *(unverified: MCP returned no table)* | No letter-spacing on the small styles (Carbon productive: 0.16 px at 14 px, 0.32 px at 12 px); our `heading-0N` numbering is shifted against Carbon's (see 6). | Add `--text-*--letter-spacing` for helper/body-compact; comment the mapping. Verify values first. | S |
| **S5** | `dialog.tsx:42`, `alert-dialog.tsx:44`, `sheet.tsx:40` | [Modal color: page overlay `$overlay`](https://carbondesignsystem.com/building-blocks/core/components/modal/specifications/#color) | `bg-black/50` is a palette colour outside `globals.css` (breaks the "semantic tokens only" rule); same value in both themes. | `--overlay` token, both themes (Carbon `$overlay` values *(unverified)*). | S |
| **S6** | `user-menu.tsx:28`, `mobile-nav.tsx:55`, `main-nav.tsx:36` | UI shell header hover *(TOC only)* | Shell hover uses `layer-hover` at 10 %: effective tint ≈ 1.29:1 (light) and **≈ 1.01:1 (dark)** on a shell that is the same in both themes; nav links change only text colour. | `--shell-hover` token (translucent white), use on all shell hovers. | S |
| **S7** | `tool-card.tsx:20` | WCAG 1.3.1 / axe `heading-order` | `/tools`: `h1` then card titles as `h3` (no `h2`). `/dashboard` and `/profile` are fine. Not scanned by the e2e axe (no best-practice tag). | `headingLevel` prop on `ToolCard`; `/tools` uses `h2`. | S |
| **S8** | `recovery-codes.tsx:81` inside `security-view.tsx:200` | Layering model (own rule: nested = `layer-2`) | `Tile` (`layer`) inside `Tile` (`layer`): no layer step, no visible boundary. By code, not by screenshot. | `bg-layer-2` on the inner tile. | S |
| **S9** | no `app/error.tsx`, `global-error.tsx` | [Error management empty states](https://carbondesignsystem.com/building-blocks/core/patterns/empty-states/) | A render error shows Next's default English screen. Hard to trigger in e2e. | Bulgarian error boundaries with „Опитай отново“; test by forcing a throw in a dev-only route or a unit-level render. | M |
| **S10** | `nav-badge.tsx:32` (`px-1.5`), `sheet.tsx:92` (`pr-14`) | Spacing scale *(unverified)* | Two off-scale paddings (6 px, 56 px); everything else in `app/` and `components/` is on the 8 px list. | `px-2`, `pr-12`. | S |
| **S11** | `docs/decisions.md` | n/a | The deviations in section 2 (field label 14 px, tag step 80, button heights, greeting weight) exist only in the Day 3 spec. | One decisions entry listing them with the reason. | S |

**Candidates, not verified** (code reading only): **C1** the identity block inside `role="menu"` (`user-menu.tsx:34`) may not be announced while arrowing through the menu; check with a screen reader. **C2** native checkbox/radio use `focus-ring` (inset 2 px) on a 16 px box (tool form, recovery codes): check visually, `outline-offset: 2px` is the usual fix. **C3** secondary button on hover: `border-strong` on `layer-hover` is 2.71:1 (3.32 at rest); the label stays 14.8:1, so likely acceptable; decide with M1/M2.

## 5. Won't-fix

| ID | Item | Reason |
|---|---|---|
| W1 | SoftArt `interactive`/`link`/`focus`/`shell` hex values | Brand (Day 3). M1, M2, M7 change *how* they are used, not the brand. |
| W2 | IBM Plex Sans via `next/font` on Tailwind/shadcn, no `@carbon/*` | D7. `code_audit` rules assume Carbon packages (`<Grid>`, `cds--*`, `.scss`), so its "use Carbon components" advice does not apply. |
| W3 | Role tag text step 80 / inverted dark | Contrast ≥ 8:1; Carbon step 70 would be lower. |
| W4 | Dialog footer: right-aligned 40 px buttons in a padded row; dialog title 16/22 `heading-01` | Carbon's full-bleed button bar and title token *(unverified: MCP returned headings only)* need a second button system; our heights are fixed by the Day 3 spec. Revisit only with the button system. |
| W5 | Native `<select>` for filters | Carbon's own Select is native; best keyboard and mobile behaviour. |
| W6 | Pagination as „Предишна / Следваща“ secondary buttons | Server-driven pages in the URL; Carbon's Pagination component targets tables with page-size select. |
| W7 | Skeleton `animate-pulse` without user action | Carbon uses skeleton states as the loading pattern; `motion-reduce:animate-none` is set. |
| W8 | Inline notification: 4 px stripe on `layer`, no tinted background | Stripe + icon + text, never colour alone; same pattern in both themes; the tinted Carbon variant *(unverified)* would need six more tokens. |

## 6. Token comparison

**Checked and consistent.** Hex or palette colour in `app/`: 0; in `components/`: 3 (S5). Rounded corners only on pills (tags, count badge, tag-remove, tag links). `font-semibold` is Carbon's 600, no bold. At most one primary button visible at a time (checked every `<Button>` without a variant in `app/`; a modal dialog counts as its own view). Spacing: 2 off-scale values (S10). Motion matches Carbon: **110 ms = `duration-fast-02`, 240 ms = `duration-moderate-02`** ([motion tokens](https://carbondesignsystem.com/building-blocks/foundations/motion/overview/#duration-tokens)), easing `cubic-bezier(0.2, 0, 0.38, 0.9)` = productive standard; reduced-motion rule present.

**Type** *(Carbon column unverified: values from Carbon's published type tokens, the MCP returned no table)*

| Ours | Size / line / weight | Closest Carbon token | Note |
|---|---|---|---|
| `helper` | 12 / 16 / 400 | helper-text-01 | no 0.32 px tracking (S4) |
| `body-compact` | 14 / 18 / 400 | body-compact-01 | no 0.16 px tracking (S4) |
| `body` | 16 / 24 / 400 | body-02 | ok |
| `heading-01` | 16 / 22 / 600 | heading-compact-02 | name differs |
| `heading-02` | 20 / 28 / 400 | heading-03 | name differs |
| `heading-03` | 28 / 36 / 400 | heading-04 | name differs |
| `heading-04` | 32 / 40 / 300 | heading-05 (400) | W: Day 3 spec |

**Contrast (computed, WCAG).** All pairs pass except the ones below; marginal passes (< 5:1) are listed.

| Pair | Ratio | Result |
|---|---|---|
| focus vs primary / danger fill (both themes) | 1.62 / 1.48 | **fail** (M1) |
| light focus vs `layer-hover` | 2.77 | **fail** (M2) |
| light `link` on `layer-hover` | 4.49 | **fail** (M7) |
| inline link vs `text-secondary` | 1.42 | **fail** without underline (M3) |
| light `focus` on page / layer | 3.08 / 3.39 | pass (marginal) |
| light error text on `layer-hover` | 4.08 | not reachable: danger-ghost hover becomes a danger fill with white text (5.0) |
| secondary button hover border (`border-strong` on `layer-hover`) | 2.71 | C3 |
| light error text on page `#F4F4F4` | 4.55 | pass (marginal) |
| light success text on page | 4.56 | pass (marginal) |
| dark `focus` on field `#393939` | 3.41 | pass (marginal) |
| shell active underline / focus on shell | 3.41 | pass (non-text) |
| light `border-strong` on field `#F4F4F4` | 3.02 | pass (marginal) |
| light `text-secondary` on `layer-hover` | 6.38 | pass |
| dark: every text and error/success pair | ≥ 4.75 | pass |

**Theme colours vs Carbon g10 / g100** *(unverified for values)*: background, layers, layer-hover, layer-2, border, text-primary/secondary and dark `error` match Carbon's neutral steps; `interactive`, `link`, `focus` differ on purpose (W1).

## 7. Overlays (probe, light + dark)

| Overlay | axe (all rules incl. best-practice) | Initial focus | Esc → focus returns to |
|---|---|---|---|
| User menu (desktop) | **serious `aria-hidden-focus` ×3 + 3 moderate** (M4) | menu container; ArrowDown → first item | trigger ✓ |
| Mobile sheet (375 px) | none | **theme radio** (S1) | „Меню“ ✓ |
| Category dialog | none | name field ✓ | trigger ✓ |
| Password dialog (forced 423) | none | password field ✓ | (opened from code, no trigger) |
| ConfirmAction alertdialog | none | „Отказ“ ✓ | trigger ✓ |
| Delete alertdialog | none | „Отказ“ ✓ | n/a (deleted) |
| Toast (Sonner) | none | n/a | n/a: `polite` region, no close button, ≈ 4.3 s (S2) |
| `/tools/[id]/edit` | none | n/a | n/a |
| Unknown URL | none | n/a | English default page (M5) |

## 8. Carbon rules for new UI (Stage 4b)

Sources: Carbon page links as noted. Where the MCP returned only headings, the rule is **our decision informed by the page's table of contents**, not a quote.

| Pattern | Rule | Carbon source |
|---|---|---|
| **Primary button budget** | The tool page already has one primary („Към сайта“). „Публикувай“, „Запази“ (inline edit) and the rating controls are **`secondary`** or `ghost`. | [Button guidelines: "Not every page needs a primary button"](https://carbondesignsystem.com/building-blocks/core/components/button/guidelines/#button) |
| **Rating input** | Carbon has **no rating component** (search returned none). Build a native `fieldset` + `legend` „Твоята оценка“ with 5 native radios drawn as stars; arrow keys come from the radios; each option named „3 звезди от 5“ (1: „1 звезда от 5“). Target ≥ 40 px. Selected = filled star **plus** the number in text; empty star outline uses `border-strong` (≥ 3:1); no new colours. Focus via `focus-ring` (after M1/M2). Saves on selection with a toast ending in a period. „Премахни оценката“ is a **ghost button** (it acts, a link navigates; the spec says "text link": decide in review). | [Radio button: accessibility TOC](https://carbondesignsystem.com/building-blocks/core/components/radio-button/accessibility/#radio-button) |
| **Comment list** | A `ul` with `border-b border-border-subtle` rows on `layer` (the pattern of `pending-queue.tsx`). Row: author `heading-01`, `<time datetime>` `helper text-secondary`, body `body-compact` with `whitespace-pre-line`, „(редактиран)“ in `helper`. Row actions „Редактирай“ / „Изтрий“ as ghost buttons (inline actions). | [Contained list: list item, inline actions, inset dividers](https://carbondesignsystem.com/building-blocks/core/components/contained-list/guidelines/#list-item) |
| **Inline edit** | „Редактирай“ swaps the row text for a `Textarea` in `Field`, focus moves into it; „Запази“ (secondary) / „Отказ“ (ghost or secondary); on both, focus returns to „Редактирай“. Counter `n / 1000` in the helper slot like the reject dialog (one format), not announced per keystroke. | [Common actions: Edit, Cancel ("secondary button or link")](https://carbondesignsystem.com/building-blocks/core/patterns/common-actions/#cancel); [Text area: character counter](https://carbondesignsystem.com/building-blocks/core/components/text-input/guidelines/#character-counter) |
| **Delete comment** | AlertDialog, „Отказ“ focused first, danger „Изтрий“ (the existing delete pattern). | [Common actions: Delete (impact levels)](https://carbondesignsystem.com/building-blocks/core/patterns/common-actions/#common-actions) *(TOC only)* |
| **Empty state** | Plain `text-body text-text-secondary`, no illustration, no second primary: „Още няма коментари. Бъди първият.“ (same as the empty states in `/tools`, `/admin`). | [Empty states pattern](https://carbondesignsystem.com/building-blocks/core/patterns/empty-states/#empty-states) *(anatomy bodies not returned)* |
| **„Покажи още“** | A **ghost button** (it loads, it does not navigate; the spec calls it a link). While loading: disabled, text „Зареждане…“, `aria-busy` on the list; a `role="status"` line „Показани: 20 от 45“; keep focus on the button, or move it to the first new row if the button disappears. | [Loading pattern: Load more options](https://carbondesignsystem.com/building-blocks/core/patterns/loading/#load-more-options) |
| **Relative dates** | `Intl.RelativeTimeFormat("bg")`, absolute date in `title` and `<time datetime>`. | Carbon date guidance not returned by the MCP: our decision. |
| **Always** | Tokens only; links in running text underlined (M3); heading order h1 → h2 (section „Оценки и коментари“), comment authors are not headings; one toast sentence ending with a period; errors inline, not in a toast; axe on the section and the delete dialog in both themes. | Day 3 spec, this report |

### Proposed `CLAUDE.md` lines (apply in 3b)
- **Status:** "Day 5 Stage 3a done: Carbon audit in `docs/carbon-audit.md`; 3b fixes in progress."
- **Decision:** "Carbon audit (Day 5 Stage 3, `docs/carbon-audit.md`): focus = `--focus` plus `--focus-inset` on filled buttons; links inside a sentence are underlined; new UI follows the report's "Carbon rules for new UI" (actions are buttons, navigation is links; the tool page keeps its single primary; toasts end with a period)."

## 9. MCP notes (for the Day 5 summary)

- **Used:** 34 `docs_search` + 1 `code_audit` (counted from the session log). `code_search`, `labs_search`, `get_charts` not used (no Carbon components or charts in the project).
- **`docs_search`:** returns a JSON string, 1–3 chunks per call (`size` 2–3), 70–230 ms, 2–6 KB per call; most of the bytes are the page's `link_texts` (table of contents). Filters `component_id`, `topic_id`, `page_type` work and are what makes it precise. Each chunk has an `anchor_url` that can be cited.
- **Worked:** focus rules and `$focus-inset` (Color), the button spec token table, motion duration tokens, tag colour tokens, modal colour table (`$overlay`), text area character counter, Load more, Common actions (cancel/edit), Empty states and Contained list pages.
- **Could not:** many chunks are **heading-only** (the bodies of tables and bullet lists seem not to be indexed): type token table, spacing scale, theme hex values, modal focus handling and typography, radio keyboard rules, toast placement/dismissal/time stamp, UI shell header, menu, link accessibility, delete impact levels. No token export; no rating component; no date-format guidance. Values marked *(unverified)* come from Carbon's published tokens and must be checked in 3b before any change.
- **`code_audit` (data note).** It sends the submitted source to IBM's server. Only frontend `.tsx` from `components/ui` and `app/ui` were allowed; **exactly one file went out**: `components/ui/button.tsx` (calibration; categories `accessibility` + `tokens`). No `.env*`, config or `backend/` file, and no page code. Result: **0 findings** on a button whose focus contrast I measured at 1.48–1.62:1: the tool is an AST rule engine (30 rules, 8 ms) that cannot compute contrast or computed styles, and its advice assumes Carbon packages. The planned batch call was therefore **not made**; every finding here comes from code reading, measurement and the probe.
- **Not covered:** screen-reader behaviour (C1), print, forced-colors mode, 200 % zoom (the sheet has a scroll fix from Day 3), Carbon values marked *(unverified)*.

## 10. Stage 3b fix list (commit order)

"Today" = suggested for the 3b session; "Backlog" = decide in review. Each item needs its test or screenshot noted.

| # | Items | Size | Verify | Suggest |
|---|---|---|---|---|
| 1 | **M3** underline inline links | S | review the 2 spots; e2e `tools.spec` empty-state hint unchanged | Today |
| 2 | **M6** remove login eyebrow | S | login screenshots (4) | Today |
| 3 | **M4** `modal={false}` on the user menu + **T1** promote the probe to `e2e/tests/a11y-overlays.spec.ts`: axe on user menu, sheet, category / password / confirm / delete dialogs, toast, edit page, light + dark (no new logins) | S + M | the new spec | Today |
| 4 | **M7** darker light `--link` | S | ghost hover; all screenshots reviewed one by one | Today |
| 5 | **M1** `--focus-inset` on filled buttons | M | focus screenshots of primary/danger in both themes; axe | Today |
| 6 | **M2** light `--focus` + `--focus-on-shell` | M | menu item, header, ghost hover; screenshot diffs reviewed, not blanket-updated | Today |
| 7 | **M5** `not-found.tsx` (+ e2e, axe light/dark) | S | new e2e | Today |
| 8 | **S1** sheet initial focus; **S2** toasts; **S7** heading order; **S8** nested tile; **S10** spacing | 5 × S | probe/e2e per item | Today |
| 9 | **S5** `--overlay` token; **S6** `--shell-hover` token | 2 × S | screenshots (dialogs, header) | Today |
| 10 | **S11** decisions entry; CLAUDE.md lines from section 8 | S | n/a | Today |
| 11 | **S4** letter-spacing | S | verify Carbon values first; every screenshot shifts | Decide (do before 4b if cheap) |
| 12 | **S3** Plex Mono | M | markdown + recovery-code screenshots | Decide (not needed by 4b) |
| 13 | **S9** error boundaries | M | forced-throw test | Backlog |
| 14 | **C1**, **C2** | S each | screen reader / visual check first | Backlog |

Rough total: must-fix ≈ 4–5 h, cheap should-fix ≈ 2–3 h, S3 + S9 ≈ 2–3 h more.
