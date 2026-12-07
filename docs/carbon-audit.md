# Carbon compliance audit (Day 5, Stage 3a)

Read-only audit of the whole frontend against IBM Carbon guidance, done with the Carbon MCP server. Spec: `docs/specs/day-5-finalization.md` (D7, Stage 3). Fixes are Stage 3b.

**Scope.** `frontend/app/globals.css` tokens, `frontend/components/ui/*`, `frontend/app/ui/*`, every page and route, and the overlays axe did not cover (user menu, mobile sheet, all dialogs, toasts, unknown URL). Date 2026-12-06, commit `3919df5`. Baseline before the audit: full Playwright run 84/84 green.
**Rules of the audit.** No `@carbon/*`, no generated Carbon code (D7). Intentional deviations (SoftArt colours, IBM Plex Sans on Tailwind/shadcn, Day 3 spec, `docs/decisions.md`) are *won't-fix*, except where they break accessibility: intent never excuses a failing contrast.
**How findings were made.** Code reading of every file in scope; static greps for rule breaks; WCAG contrast computed for every token pair (script, scratchpad); a throwaway Playwright + axe probe on 8 overlays/pages in light and dark (owner session, no logins, nothing committed); Carbon guidance from 34 `docs_search` calls. **Carbon values the MCP could not return are marked *(unverified)*** (see section 8).

## 1. Summary

| Rank | Count | Items |
|---|---|---|
| **Must-fix** (accessibility or clear inconsistency) | **7**, **all fixed in Stage 3b-1** (section 11) | M1 focus on filled buttons, M2 focus on hover surfaces, M3 inline links, M4 user menu axe, M5 English 404, M6 login eyebrow, M7 ghost hover contrast |
| **Should-fix** | **11**, **9 fixed in Stage 3b-2** (section 12), 2 in the backlog | S1 sheet focus, S2 toasts, S4 type tracking, S5 overlay token, S6 shell hover, S7 heading order, S8 nested tile, S10 spacing, S11 record deviations: fixed. S3 mono font, S9 error boundary: backlog |
| **Won't-fix** (with reason) | **8** | W1–W8 |
| Candidates, not verified | 3 | C3 accepted (3b-2); C1, C2 in the backlog |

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
| **M1** ✔ `16bef80` | `globals.css:272` (`focus-ring`), `button.tsx:12` | [Button spec: focus = `$focus` + `$focus-inset`](https://carbondesignsystem.com/building-blocks/core/components/button/specifications/#danger-primary-button-interactive-state-color); [Color: focus ≥ 3:1, `$focus-inset`](https://carbondesignsystem.com/building-blocks/foundations/color/overview/#selected); WCAG 1.4.11 | Focus ring #1494D2 on a primary (#0E6FA3) or danger (#DA1E28) fill is **1.62:1 / 1.48:1**, both themes. Screenshot confirms: a faint lighter edge. | Add `--focus-inset` (light #FFFFFF: 5.5 on primary, 5.0 on danger, 3.39 against `--focus`; dark #161616: 3.29 on primary, 3.62 on danger, 5.34 against `--focus`) and draw it inside the ring on `primary`, `danger`, `dangerGhost:hover`. | M |
| **M2** ✔ `30792e3` | `globals.css:46`, `dropdown-menu.tsx:75,97,141,227`, header/nav focus | same | Light `--focus` #1494D2 on `layer-hover` (every focused menu item, hovered ghost/tile) is **2.77:1** (< 3). | Light `--focus` → #0E6FA3 (4.49 on `layer-hover`, 5.0 page, 5.5 layer); dark unchanged (3.4–5.3). It is 2.1:1 on the shell, so add `--focus-on-shell` #FFFFFF (11.55) for header links, user menu trigger, menu button. | M |
| **M3** ✔ `41fc250` | `review-banner.tsx:102`, `tools-browser.tsx:265` | [Link a11y: contrast](https://carbondesignsystem.com/building-blocks/core/components/link/accessibility/#link) *(heading only)*; WCAG 1.4.1 (A) | Links **inside a sentence** have no underline at rest; link vs surrounding text is **1.42:1** (needs 3:1 or an underline). | Underline inline links (`underline underline-offset-2`); standalone links keep underline on hover. | S |
| **M4** ✔ `81017e2` | `user-menu.tsx:27` | axe `aria-hidden-focus` (serious), WCAG 4.1.2 | With the user menu open, axe reports **serious `aria-hidden-focus` ×3** (skip link, `header`, `main`: Radix's modal menu sets `aria-hidden` on them, they stay focusable) + moderate `region`, `landmark-one-main`, `page-has-heading-one`. Same in dark. The existing e2e gate (serious/critical) would fail on it. | `modal={false}` on this `DropdownMenu` (a menu is a non-modal popover); re-scan. | S |
| **M5** ✔ `fd8ad65` | no `app/not-found.tsx` | [Empty states / error management](https://carbondesignsystem.com/building-blocks/core/patterns/empty-states/); Day 3 copy rules | An unknown URL shows Next's default page: **English** „404 This page could not be found.“, white, unstyled (screenshot), inside a Bulgarian app. | Add `app/not-found.tsx`: `h1` + text + secondary button „Към таблото“, tokens only, Bulgarian; e2e + axe light/dark. | S |
| **M6** ✔ `14fbb1a` | `login/page.tsx:17` | Day 3 rule "no eyebrow labels above headings" | `<p>AI инструменти</p>` above the „Вход“ `h1` repeats the top-bar brand. | Remove it. | S |
| **M7** ✔ `0082be8` | `globals.css:45` (`--link` light), `button.tsx:20` | WCAG 1.4.3 | `ghost` button hover: `text-link` #0E6FA3 on `layer-hover` #E8E8E8 is **4.49:1** (< 4.5). | Light `--link` #0D6A9B (4.83 on `layer-hover`, 5.91 on layer). | S |

## 4. Should-fix

| ID | Where | Carbon reference | Finding | Change | Size |
|---|---|---|---|---|---|
| **S1** ✔ `f7c0471` | `mobile-nav.tsx:60`, `sheet.tsx:61` | [Modal: focus handling](https://carbondesignsystem.com/building-blocks/core/components/modal/accessibility/#modal) *(TOC only)* | Probe: on open, focus lands on the **theme radio** at the bottom (Radix skips links when choosing the first focusable), not on the first nav link. Esc returns focus to „Меню“ correctly. | `onOpenAutoFocus` → focus the first nav link (or the close button). | S |
| **S2** ✔ `72296b8` | `sonner.tsx:18`, `review-actions.tsx:142`, `settings-form.tsx:87`, `users-list.tsx:132`, `recovery-codes.tsx:49` | [Notification: toast](https://carbondesignsystem.com/building-blocks/core/components/notification/guidelines/#notification) *(placement/dismissal bodies not returned: verify by hand)* | Probe: live region exists (`polite`) but its name is English „Notifications alt+T“; no close button; auto-dismiss ≈ 4.3 s, also for the error toast that carries an instruction („Маркирай кодовете…“); position bottom-right; 3 toasts lack the final period the copy rules use. | `containerAriaLabel="Известия"`; `closeButton`; error toasts with `duration: Infinity`; add the periods; check placement against Carbon by hand. | S |
| **S3** → backlog | `globals.css:331-345`, `tool-form.tsx:392,407`, `recovery-codes.tsx:84`, `enable-two-factor.tsx:130` | [Typography: mono font stack](https://carbondesignsystem.com/building-blocks/foundations/typography/overview/#typography) *(TOC only)* | Markdown `code`/`pre` have **no monospace** (render in Plex Sans); `font-mono` elsewhere is the system stack, not Plex Mono. | `next/font` IBM Plex Mono 400, `--font-mono`, use in `.markdown code/pre` and `font-mono`. | M |
| **S4** ✔ `92d2a4c` | `globals.css:239-257` | Type tokens *(unverified: MCP returned no table)* | No letter-spacing on the small styles (Carbon productive: 0.16 px at 14 px, 0.32 px at 12 px); our `heading-0N` numbering is shifted against Carbon's (see 6). | Add `--text-*--letter-spacing` for helper/body-compact; comment the mapping. **Values verified** (Stage 3b-1): body-compact-01 0.16 px, helper-text-01 0.32 px; done in 3b-2. | S |
| **S5** ✔ `e2b17dc` | `dialog.tsx:42`, `alert-dialog.tsx:44`, `sheet.tsx:40` | [Modal color: page overlay `$overlay`](https://carbondesignsystem.com/building-blocks/core/components/modal/specifications/#color) | `bg-black/50` is a palette colour outside `globals.css` (breaks the "semantic tokens only" rule); same value in both themes. | `--overlay` token, both themes (Carbon `$overlay` = rgba(0,0,0,0.6), **verified** in Stage 3b-1; done in 3b-2). | S |
| **S6** ✔ `e2b17dc` | `user-menu.tsx:28`, `mobile-nav.tsx:55`, `main-nav.tsx:36` | UI shell header hover *(TOC only)* | Shell hover uses `layer-hover` at 10 %: effective tint ≈ 1.29:1 (light) and **≈ 1.01:1 (dark)** on a shell that is the same in both themes; nav links change only text colour. | `--shell-hover` token (translucent white), use on all shell hovers. | S |
| **S7** ✔ `481c98d` | `tool-card.tsx:20` | WCAG 1.3.1 / axe `heading-order` | `/tools`: `h1` then card titles as `h3` (no `h2`). `/dashboard` and `/profile` are fine. Not scanned by the e2e axe (no best-practice tag). | `headingLevel` prop on `ToolCard`; `/tools` uses `h2`. | S |
| **S8** ✔ `e9042d3` | `recovery-codes.tsx:81` inside `security-view.tsx:200` | Layering model (own rule: nested = `layer-2`) | `Tile` (`layer`) inside `Tile` (`layer`): no layer step, no visible boundary. By code, not by screenshot. | `bg-layer-2` on the inner tile. | S |
| **S9** → backlog | no `app/error.tsx`, `global-error.tsx` | [Error management empty states](https://carbondesignsystem.com/building-blocks/core/patterns/empty-states/) | A render error shows Next's default English screen. Hard to trigger in e2e. | Bulgarian error boundaries with „Опитай отново“; test by forcing a throw in a dev-only route or a unit-level render. | M |
| **S10** ✔ `e9042d3` | `nav-badge.tsx:32` (`px-1.5`), `sheet.tsx:92` (`pr-14`) | Spacing scale *(unverified)* | Two off-scale paddings (6 px, 56 px); everything else in `app/` and `components/` is on the 8 px list. | `px-2`, `pr-12`. | S |
| **S11** ✔ (docs commit, section 12) | `docs/decisions.md` | n/a | The deviations in section 2 (field label 14 px, tag step 80, button heights, greeting weight) exist only in the Day 3 spec. | One decisions entry listing them with the reason. | S |

**Candidates, not verified** (code reading only). Status after 3b-2: **C3 accepted**, **C1 and C2 in the backlog** (`docs/decisions.md`). **C1** the identity block inside `role="menu"` (`user-menu.tsx:34`) may not be announced while arrowing through the menu; check with a screen reader. **C2** native checkbox/radio use `focus-ring` (inset 2 px) on a 16 px box (tool form, recovery codes): check visually, `outline-offset: 2px` is the usual fix. **C3** secondary button on hover: `border-strong` on `layer-hover` is 2.71:1 (3.32 at rest); the label stays 14.8:1, so likely acceptable; decide with M1/M2.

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

### Proposed `CLAUDE.md` lines (applied in Stage 3b-2, see section 12)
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
| 1 | **M3** underline inline links | S | review the 2 spots; e2e `tools.spec` empty-state hint unchanged | **Done** `41fc250` |
| 2 | **M6** remove login eyebrow | S | login screenshots (4) | **Done** `14fbb1a` |
| 3 | **M4** `modal={false}` on the user menu + **T1** promote the probe to `e2e/tests/a11y-overlays.spec.ts`: axe on user menu, sheet, category / password / confirm / delete dialogs, toast, edit page, light + dark (no new logins) | S + M | the new spec | **Done** `81017e2` |
| 4 | **M7** darker light `--link` | S | ghost hover; all screenshots reviewed one by one | **Done** `0082be8` |
| 5 | **M1** `--focus-inset` on filled buttons | M | focus screenshots of primary/danger in both themes; axe | **Done** `16bef80` |
| 6 | **M2** light `--focus` + `--focus-on-shell` | M | menu item, header, ghost hover; screenshot diffs reviewed, not blanket-updated | **Done** `30792e3` |
| 7 | **M5** `not-found.tsx` (+ e2e, axe light/dark) | S | new e2e | **Done** `fd8ad65` |
| 8 | **S1** sheet initial focus; **S2** toasts; **S7** heading order; **S8** nested tile; **S10** spacing | 5 × S | probe/e2e per item | **Done** S1 `f7c0471`, S2 `72296b8`, S7 `481c98d`, S8 + S10 `e9042d3` |
| 9 | **S5** `--overlay` token; **S6** `--shell-hover` token | 2 × S | screenshots (dialogs, header) | **Done** `e2b17dc` |
| 10 | **S11** decisions entry; CLAUDE.md lines from section 8 | S | n/a | **Done** (docs commit) |
| 11 | **S4** letter-spacing | S | verify Carbon values first; every screenshot shifts | **Done** `92d2a4c` |
| 12 | **S3** Plex Mono | M | markdown + recovery-code screenshots | Backlog (decided in 3b-2) |
| 13 | **S9** error boundaries | M | forced-throw test | Backlog |
| 14 | **C1**, **C2** | S each | screen reader / visual check first | Backlog |

Rough total: must-fix ≈ 4–5 h, cheap should-fix ≈ 2–3 h, S3 + S9 ≈ 2–3 h more.

## 11. Stage 3b-1 results (must-fix, rows 1–7)

Date 2026-12-06, branch `feat/day-5-finalization`, baseline: 84/84 green before the audit; screenshots of the 12 pages × 2 widths × 2 themes captured before the first change and diffed after every commit. Stage 3b-2 (should-fix, rows 8–14) is section 12.

**Carbon values verified** (they were *(unverified)* in 3a): `$focus-inset` #ffffff (light), body-compact-01 letter-spacing 0.16 px, helper-text-01 0.32 px, `$overlay` rgba(0,0,0,0.6). Only the first one is used in 3b-1 (M1). The dark `--focus-inset` stays #161616 as measured in 3a (Carbon's dark value was not verified).

### 11.1 Commits

| Row | Item | Commit | Change | Verified by |
|---|---|---|---|---|
| 1 | M3 | `41fc250` | The two links inside a sentence (`review-banner.tsx`, `tools-browser.tsx`) are underlined at rest (`underline underline-offset-2`). | `tools.spec` + `status-visibility.spec` 14/14; screenshots unchanged (these views are not in the set) |
| 2 | M6 | `14fbb1a` | Login eyebrow `<p>` and its wrapper removed. | `auth.spec` + login axe 19/19; 4 login screenshots reviewed |
| 3 | M4 + T1 | `81017e2` | `<DropdownMenu modal={false}>` in `user-menu.tsx`. New `e2e/tests/a11y-overlays.spec.ts` (+ README line). | the new spec, before and after (11.3); `navigation.spec`; e2e typecheck |
| 4 | M7 | `0082be8` | Light `--link` #0e6fa3 → #0d6a9b. | contrast re-measured; axe 49/49; 12 light screenshots reviewed one by one |
| 5 | M1 | `16bef80` | Token `--focus-inset` (light #fff, dark #161616), utility `focus-inset` (1 px inset line inside the ring), used by `primary`, `danger`, and `dangerGhost` on hover. | focus probe, zoomed, light + dark; axe 49/49; screenshots at rest unchanged |
| 6 | M2 | `30792e3` | Light `--focus` → #0e6fa3; token `--focus-on-shell` #fff; `<header>` re-points `--focus` to it. | contrast re-measured; header/menu/tile/mobile probe screenshots, light + dark; navigation + axe 55/55 |
| 7 | M5 | `fd8ad65` | `app/not-found.tsx` (Bulgarian, Server Component, secondary button „Към таблото“), `e2e/tests/not-found.spec.ts`. | the spec (light, dark, status 404); lint; typecheck; 4 screenshots reviewed |

### 11.2 Contrast, before → after (same script, same `Lum`/`CR` functions as 3a)

| Pair | Before | After | Need |
|---|---|---|---|
| **M7** light link on `layer-hover` (ghost hover) | 4.49 ✗ | **4.83** ✓ | 4.5 |
| M7 light link on `layer` / page | 5.50 / 5.00 | 5.91 / 5.38 | 4.5 |
| **M1** focus ring vs primary fill, light | 1.62 ✗ | 1.00 (ring = fill, see note 1) | 3 |
| M1 focus ring vs danger fill, light | 1.48 ✗ | 1.10 (see note 1) | 3 |
| M1 focus ring vs primary / danger fill, dark | 1.62 / 1.48 ✗ | 1.62 / 1.48 (unchanged) | 3 |
| M1 **inset** vs primary / danger fill, light | n/a | **5.50 / 5.00** ✓ | 3 |
| M1 **inset** vs primary / danger fill, dark | n/a | **3.29 / 3.62** ✓ | 3 |
| M1 inset vs the ring, light / dark | n/a | 5.50 / 5.34 ✓ | 3 |
| M1 inset vs hover fills (primary / danger), light | n/a | 7.46 / 5.95 ✓ | 3 |
| M1 inset vs hover fills (primary / danger), dark | n/a | **2.43 ✗** / 3.04 ✓ (see note 2) | 3 |
| **M2** light focus on `layer-hover` | 2.77 ✗ | **4.49** ✓ | 3 |
| M2 light focus on `layer` / page / field | 3.39 / 3.08 / 3.08 | 5.50 / 5.00 / 5.00 | 3 |
| M2 dark focus on `layer-hover` / `layer` / page / field | 3.73 / 4.47 / 5.34 / 3.41 | unchanged | 3 |
| M2 focus on the shell (the header used the light focus) | 3.41 | **11.55** (`--focus-on-shell`; the new light focus would be 2.10) | 3 |

1. **Light ring = primary fill.** The ring was 1.62:1 against the fill and is now the same colour, so on a filled button the *indicator is the white inset line* (5.5 on primary, 5.0 on danger), as in Carbon where `$focus` and the primary fill are the same blue. The ring still reads on every neutral surface (above). Verified on zoomed screenshots.
2. **New finding, not fixed: dark inset vs primary hover fill is 2.43:1** (below 3). It only applies while a keyboard-focused primary button is also under the mouse in dark mode; the ring itself is 5.34 against the inset. Per the instructions the dark inset stays #161616. No other dark grey helps (measured on the hover fill: #262626 2.03, #393939 1.55, #161616 2.43); only a **white** inset would pass everywhere in dark (7.46 on the hover fill, 5.5 on the fill, 3.39 against the ring), and that is not the value the audit measured for Carbon. Decide in 3b-2 or accept it as a known limit.

### 11.3 T1: the overlay spec before and after M4

`a11y-overlays.spec.ts`, 14 tests (7 overlays × light/dark), stored owner session, no new logins, nothing destructive confirmed.

- **Before** `modal={false}`: 12 passed, **2 failed**: `user menu` in light **and** dark, `aria-hidden-focus` (serious): the skip link (`.focus:not-sr-only`), `header` and `#main`.
- **After:** 14/14 passed. Esc still returns focus to the trigger, an outside click still closes the menu (throwaway probe). Tab does nothing in a Radix menu, modal or not (`react-menu` `index.mjs:342`), so that is not a change.
- The first version of the spec also failed once on `Animation.finished` rejecting for a toast; `settle` now ignores a cancelled animation.

### 11.4 Screenshots: which changed and why

Method: 48 pages (12 × 375/1280 × light/dark) before the first change, re-captured after every commit and compared pixel by pixel (changed pixels + bounding box, the header clock ignored). Boxes that are not obviously noise were opened with a red overlay of the changed pixels on the new screenshot, one file at a time. **Nothing was blanket-updated** (the screenshots are not committed: `e2e/screenshots/` is ignored).

| After commit | Changed | Why | Not changed |
|---|---|---|---|
| M3 | none | the two links are in views outside the set | all 48 |
| M6 | `login-{375,1280}-{light,dark}` (4) | the eyebrow is gone; heading, tile and form move up **26 px** (18 px line + 8 px gap); reviewed each, nothing else moved | the other 44 |
| M7 | **12 light** shots: `dashboard`, `tool-detail`, `tool-new`, `security`, `admin-pending`, `admin-tools` × 375/1280 | link-coloured text is darker: section links, back link, category link, „Нова категория“, „Към профила“, queue names and URLs, admin-table names; the red overlay sat on link text only in all 12 | all dark shots (dark `--link` unchanged), `profile`, `tools`, `login`, `admin-audit`, `admin-settings` |
| M1 | none | focus is not on screen when a page is photographed | all 48 |
| M2 | none | same | all 48 |
| M5 | none (the page is new and is not in `PAGES`; 4 one-off shots reviewed, one bug found, see 11.5) | | all 48 |

**Noise that is not a change** (identified every time, never counted): the header clock; the test tool's name `E2E smoke screenshots <Date.now()>` (digits differ per run) on `dashboard`, `profile`, `tools`, `admin-tools`, `tool-detail`; and the `admin-audit` pages, whose rows grow and carry times with every e2e run (so their height and pixels differ).

### 11.5 Notes

- **Header override proved, not assumed.** `focus-ring` draws `outline: 2px solid var(--focus)` straight from the raw property (it reads neither `--color-focus` from `@theme inline` nor `--ring`), so `[--focus:var(--focus-on-shell)]` on `<header>` reaches it. Screenshots of the brand link, a nav link, the user-menu trigger and the mobile menu button show a white ring in light **and** dark; the user-menu items (portalled out of the header) keep the normal ring (dark blue in light, #1494d2 in dark).
- **M5 screenshot review found a real bug that axe cannot see:** `buttonVariants()` on a plain `Link` lost its border (base `border-transparent` beat the variant's `border-border-strong`); `Button` avoids this with `cn()` (tailwind-merge). `not-found.tsx` uses `cn(buttonVariants(...))`. Rule for later: `buttonVariants` outside `Button` goes through `cn()`.
- The e2e checks the **404 status** of the unknown URL: the Next docs warn that after streaming has started the status can stay 200; here it is 404.
- Still open from the audit after 3b-1: everything in section 4 (S1–S11) and the candidates C1–C3 (rows 8–14 of the fix list). Done in Stage 3b-2 (section 12).

### 11.6 Checks

- `docker compose exec frontend npm run lint`: clean. `npm run typecheck` (frontend, `next typegen && tsc --noEmit`): clean. `e2e` `npm run typecheck`: clean.
- Full Playwright suite (once, at the end, via the `test-runner` agent): **101 passed, 0 failed, 0 skipped, 0 flaky** (4.9 min; `setup`, `chromium`, `policy`). That is the 84 of the baseline + 14 overlay tests (`a11y-overlays.spec.ts`) + 3 not-found tests (`not-found.spec.ts`). No backend tests: frontend-only stage.

## 12. Stage 3b-2 results (should-fix, rows 8–14)

Date 2026-12-06, branch `feat/day-5-finalization`, baseline: 101/101 green at the end of 3b-1. Decisions and the accepted items are in `docs/decisions.md`, "Stage 3b".

### 12.1 Commits

| Row | Items | Commit | Change | Verified by |
|---|---|---|---|---|
| 8 | **S1** | `f7c0471` | `onOpenAutoFocus` on the sheet focuses the first nav link (a ref on the first item). | The sheet test now asserts the first link has focus and that Esc returns focus to „Меню“; it **fails on the old code** (focus "inactive") and passes now. |
| 8 | **S2** | `72296b8` | Toaster: top right below the bar, `closeButton`, region „Известия“, close button „Затвори известието“, restyled in `globals.css`; the copy-failed toast has `duration: Infinity`; four toast texts got their final period. | New test (light + dark): clipboard refuses, toast still there after 6 s, axe with it open, **Alt+T → Tab → Tab** reaches the close button, Enter closes it. The recovery-code endpoints are mocked (the owner's real codes are never replaced). Specs that assert toast texts (admin, two-factor-policy, tools): 103 passed. |
| 8 | **S7** | `481c98d` | `ToolCard`/`ToolGrid` take `headingLevel`; `/tools` passes 2. | New `checkHeadingOrder` (axe `heading-order`, any violation fails) over all 12 pages: **fails only `/tools` on the old code**, passes now. |
| 8 | **S8**, **S10** | `e9042d3` | Inner recovery-codes tile `bg-layer-2`; badge `px-2`; sheet header `pr-12`. | Probe of the codes view (dark: the inner panel reads against the outer tile); navigation, overlay and admin specs 41/41. |
| 9 | **S5**, **S6** | `e2b17dc` | Tokens `--overlay` (rgba 0,0,0,0.6) and `--shell-hover` (white 12 %); Dialog, AlertDialog, Sheet use `bg-overlay`; user menu, menu button and inactive nav links use `bg-shell-hover`. | Probes (below); navigation + a11y + overlay specs 69/69. |
| 11 | **S4** | `92d2a4c` | `--text-helper--letter-spacing: 0.32px`, `--text-body-compact--letter-spacing: 0.16px` plus the mapping comment. | Computed style in the browser: 0.32px at 12 px, 0.16px at 14 px; screenshot review below. |
| 10 | **S11** + docs | the commit with this section | decisions entry (deviations from section 2, C3, dark inset, Stage 4b wording, backlog), spec wording, `CLAUDE.md`, `e2e/README.md`, this file. | n/a |

S3, S9, C1, C2 are not done: one line each in the Day 5 backlog of `docs/decisions.md`. C3 is accepted there.

### 12.2 What Carbon said, and what is ours

- **Fetched** (notification usage, style and accessibility pages): toasts come "from the top right", "should always be easily dismissed", may have a close button and may time out (example 5 s); no rule for error toasts; Esc closes a dismissible notification. The accessibility page says toasts "do not receive focus", i.e. a toast must not take focus on its own. Ours never does; the persistent error toast is only reachable when the user asks for it (Alt+T), so it can be dismissed with the keyboard (decisions entry). This is in line with Carbon, not a deviation. Placement **is stated**, so the "keep bottom-right, mark unverified" fallback did not apply. Not stated: position relative to the UI shell header, so the 56 px top offset is our choice.
- **Verified values used:** letter-spacing 0.32 / 0.16 px, `$overlay` rgba(0,0,0,0.6).
- **Our values (not Carbon):** `--shell-hover` white 12 %, toast offset, 32 px close button.

### 12.3 Contrast (same method as 3a)

| Pair | Before | After | Need |
|---|---|---|---|
| Shell hover fill vs `shell`, light | 1.29 | **1.43** (#2e5373) | visible state change (no ratio required) |
| Shell hover fill vs `shell`, dark | **1.02** (invisible) | 1.43 | same |
| White text on the hover fill | n/a | 8.07 | 4.5 |
| `shell-text-muted` on the hover fill | n/a | 5.28 | 4.5 |
| White focus ring on the hover fill | n/a | 8.07 | 3 |
| Active-link underline (`shell-active`) on the hover fill | n/a | **2.38** ✗ | 3: so the active nav link has **no** hover fill (its underline stays 3.41 on the bar) |

### 12.4 Screenshots: which changed and why

Method as in 3b-1: 48 pages (12 × 375/1280 × light/dark), compared pixel by pixel after every commit (changed pixels + bounding box, below-the-header box separately), red-pixel overlays for boxes that were not obviously noise. The **noise floor was measured first** by re-capturing the untouched app: the header clock (x ≈ 1060–1090, y 19–28), the timestamped test-tool name `E2E smoke screenshots <Date.now()>` on `dashboard`, `profile`, `tools`, `admin-tools`, `tool-detail` (a 12–20 px high box at the name), and `admin-audit` (rows grow with every e2e run). Nothing was blanket-updated (the screenshots are not committed).

| After commit | Changed beyond noise | Why |
|---|---|---|
| S1 + S2 (one capture, the first after S1) | none | the sheet and toasts are not in the set |
| S7 | none | h3 → h2 with the same class, pixel-identical |
| S8 + S10 | every owner shot at **1280** (the pages with the header and the badge) | the pending badge is about 3 px wider (`px-2`); the overlay of `security-1280-light` shows red only on the badge and the clock. 375 shots and `login` unchanged |
| S5 + S6 | none | no scrim or hover state in the set; checked with probes instead: hovered nav link (dark), hovered user-menu trigger (light), category dialog (dark), mobile sheet (light) opened; the other probe shots of the same run (hover on the menu button, the alertdialog, the remaining scheme of each) were captured but **not opened** |
| S4 | **all 48** | text at 12 and 14 px is wider |

**S4 review.** The boxes of all 48 were checked: every one starts in the top bar (y 14–21) or at the first text block and covers text only; 6 shots change height, the rest keep it (so no layout shift at 1280). **Opened (12 page types, alternating theme and width):** `login-375-light`, `dashboard-1280-dark`, `tools-1280-light`, `tool-detail-375-dark`, `tool-new-375-light`, `profile-1280-dark`, `security-1280-light`, `users-375-dark`, `admin-pending-375-light`, `admin-tools-1280-dark`, `admin-audit-375-light`, `admin-settings-375-dark`. **Opened because the box showed more than text** (height changed): `admin-pending-375-light` and `admin-tools-375-light`, each next to its version before S4. Not opened: the other 35 (their boxes were text only, and each page type was opened once in one theme and width).

Findings: the extra width wraps the „г.“ of „Обновен 5.12.2026 г.“ onto its own line in three rows at 375 px (`admin-pending`: Perplexity, +16 px; `admin-tools`: Perplexity and ChatGPT, +32 px). That is reflow, nothing overflows or overlaps; a non-breaking space in that label is in the backlog. `admin-audit-375` changed height (4152 → 4080) because its rows are different log entries each run, not because of the tracking; its layout is intact.

### 12.5 Checks

- `docker compose exec frontend npm run lint`: clean. `npm run typecheck` (frontend) and `e2e` `npm run typecheck`: clean (checked after every commit).
- Full Playwright suite (once, at the end, via the `test-runner` agent): **115 passed, 0 failed, 0 skipped, 0 flaky** (5.2 min; `setup` 7, `chromium` 104, `policy` 4). That is the 101 of 3b-1 + 2 error-toast tests (light, dark) + 12 heading-order tests (one per page).
- No backend tests: frontend-only stage.

## 13. Stage 4b results (ratings and comments UI, final check of the new components)

Date 2026-12-06, branch `feat/day-5-finalization`. Scope: only the new code (`frontend/app/tools/[id]/feedback/`, the rating line in `tool-card.tsx`, the admin label). Method as in 3a: code reading against section 8, grep, contrast measured with the same `Lum`/`CR` formula, screenshots. `code_audit` was **not** used (it sends source to IBM and found nothing in 3a).

### 13.1 Guidance used (Carbon MCP, at the plan)
`docs_search` for: radio button keyboard rules (single tab stop, arrow keys), text area character counter, common actions (edit, cancel "secondary button or link", delete impact levels, post-deletion: remove from the list + success notification), loading › load more, overflow › "Show more" buttons, contained list keyboard interactions, notification toast guidelines. `code_search "star rating"`: **no rating component** (only Select/ComboBox came back), so the widget is ours, built on native radios. Where a page returned headings only, the rule is our decision, as in section 8.

### 13.2 Code reading against section 8
| Rule | Result |
|---|---|
| One primary per view | pass: nothing in `feedback/` is primary; „Публикувай“, „Запази“ are `secondary`, „Отказ“, „Редактирай“, „Покажи още“, „Премахни оценката“ are `ghost`, „Изтрий“ is `dangerGhost` / the dialog's `danger` |
| Actions are buttons, navigation is links | pass: there is no link in the section |
| Tokens only | pass: grep for hex and palette colours in `feedback/` and `tool-card.tsx` finds none |
| Plain text | pass: grep for `dangerouslySetInnerHTML`, `react-markdown`, `Markdown` finds only the comment that forbids them |
| Toasts end with a period, errors inline | pass: five success toasts, every error is an `InlineError` or a field error |
| Heading order | pass: h1 → h2 „Оценки и коментари“ → h3 „Коментари“, authors are not headings (axe `heading-order` over `tool-detail` is green) |
| Label in name | pass: „Редактирай коментара от …“, „Изтрий коментара от …“ start with the visible word |
| Touch target ≥ 40 px | pass: star labels `size-10`, buttons `h-10` |
| Focus | pass: `focus-ring` on buttons and the heading, `focus-ring-within` (2 px `--focus`, inset) on the star label; focus returns to „Редактирай“ after an edit, goes to the first radio after „Премахни оценката“, to the first new row after „Покажи още“ and to the „Коментари“ heading after a delete |
| Keyboard | pass: the radio group is one tab stop with arrow keys (tested); Esc cancels an edit and closes the dialog; „Покажи още“ keeps focus while loading (`aria-disabled`) |
| Draft reset | pass: cleanup effects, pinned by tests |

Two deliberate deviations from section 8 (both stronger, recorded in `docs/decisions.md`): the author name is semibold `body-compact`, not `heading-01`; the outline star uses `text-primary`/`text-secondary`, not `border-strong`.

**Must-fix: none. Should-fix / won't-fix: none new.** Not covered: real screen-reader output (the same gap as C1), forced-colors mode, 200 % zoom of the section.

### 13.3 Contrast (same formula as 3a and 3b)
| Pair | Light | Dark | Need |
|---|---|---|---|
| Filled star and rating text, `text-primary` on the page | 16.45 | 16.45 | 4.5 |
| Outline star, helper text, `text-secondary` on the page | 7.10 | 10.59 | 4.5 |
| Rating line, `text-secondary` on a tile | 7.81 | 8.86 | 4.5 |
| Rating line on a hovered tile | 6.38 | 7.40 | 4.5 |
| „Редактирай“, „Покажи още“ (`link`) on the page | 5.38 | 7.44 | 4.5 |
| Same on `layer-hover` | 4.83 | 5.20 | 4.5 |
| „Изтрий“ (`error`) on the page | **4.55** | 7.63 | 4.5 |
| „Изтрий“ hovered: white on `danger` | 5.00 | 5.00 | 4.5 |
| Focus outline (`--focus`) on the page | 5.00 | 5.34 | 3 |
| Focus outline on a field background | 5.00 | 3.41 | 3 |
| Textarea border (`border-strong`) on the page | 3.02 | 5.45 | 3 |
| Counter, `text-secondary` on a field | 7.10 | 6.76 | 4.5 |

All pass. The tightest is „Изтрий“ in the light theme (4.55:1, an existing token pair, not changed here); axe passes with the section open in both themes.

### 13.4 Screenshots
Same process as 3b (pixel diff + bounding box, the header clock and the timestamped test-tool name are the noise floor). 48 shots compared before the first frontend commit and after the last one; **changed beyond noise:** `dashboard`, `tools`, `profile` (tiles grew by the rating line), `tool-detail` (the new section, +388 px at 1280, +442 px at 375). Unchanged: login, security, users, tool-new, admin-pending, admin-settings; `admin-tools` and `admin-audit` only by noise (a test tool's name, a longer log). **Opened:** `dashboard-1280-light`, `tools-375-dark` (cards), `tool-feedback-1280-light`, `tool-feedback-375-dark` (the new section: stars, counter, a multi-line comment, an edited mark, the owner's own row with both buttons, no overflow). Not opened: the other 48 files (each page type was opened once, in one theme and width). The Next.js dev badge shows in the corner of the section shots; it exists only in dev.

### 13.5 MCP notes (Stage 4b)
Used `docs_search` and one `code_search` at the plan; nothing at the audit. **Disable the Carbon MCP server after this stage** (`/mcp`): the project has no Carbon packages and the audit is finished.