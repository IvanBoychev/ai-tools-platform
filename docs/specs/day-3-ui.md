# Day 3: UI/UX (design system, navigation, dark mode, Playwright)

Read together with `CLAUDE.md`, `docs/specs/day-2-ai-tools.md` (Stage 6 = Playwright smoke tests) and the Day 1/Day 2 decisions.

## Goal

Make the platform pleasant, consistent and accessible: a Carbon-based design system in SoftArt colours, light/dark/system theme, role-based navigation, responsive layout down to 375 px. Before the redesign, add Playwright smoke tests so functional regressions are caught while the UI changes.

Day 3 acceptance (from the assignment):
- The main screens (dashboard, tools list, add tool, profile) look clean and ordered.
- The layout works on mobile.
- Navigation is simple and logical.
- The UI respects roles and UX principles.

## Decisions

| # | Decision | Why |
|---|---|---|
| D1 | Playwright runs on the **Windows host** in `e2e/` (own `package.json`). Documented exception to "never run npm on the host". | The browser calls the API at `localhost:8201` and CORS/cookies are bound to `localhost:8200`. Inside a container `localhost` is the container itself, and `host.docker.internal` changes the origin, which breaks CORS and cookies. |
| D2 | **Tailwind v4 + shadcn/ui** (Radix underneath) only for Dialog, DropdownMenu, Sheet, Sonner. Restyled to Carbon rules. **No `@carbon/react`.** | Radix solves focus trapping, Escape, keyboard and ARIA. Carbon React is built around Sass and would clash with Tailwind/PostCSS and the existing screens; its components also carry IBM's look. |
| D3 | Carbon **principles** via our own tokens and components. | Clean, professional look; built-in theming model. |
| D4 | Font: **IBM Plex Sans** (Carbon's typeface). | Has Bulgarian Cyrillic forms since v3.5 (OpenType `locl` BGR, active with `lang="bg"`). |
| D5 | Theme: **System (default) / Light / Dark**, via `next-themes` and `data-theme` on `<html>`. | Carbon guidance: follow the OS when the user has not chosen. `next-themes` prevents the flash of the wrong theme and stores the choice. |
| D6 | Owner-only section: **„Потребители“** (read-only list: name, email, role). | Small, uses existing data, makes the role-based nav visible. Category admin stays in the backlog (merge/delete edge cases). |
| D7 | Add/edit tool stay **pages**. **Dialogs** for: new category (from the form), delete confirmation. | The form is large and has uploads; a dialog is poor on phones. Intercepting-route modals rejected as unnecessary complexity. |
| D8 | Icons: `lucide-react` (ships with shadcn). | Avoid mixing two icon sets. |
| D9 | Components use **semantic tokens only**: no raw hex, no Tailwind palette colours (`gray-500`, `blue-600`, …) in components. | One source of truth; dark mode works without `dark:` classes everywhere. |

## Design system

### Carbon rules (apply everywhere)

- **Layers, not shadows.** Page = `background`; cards/panels = `layer`; nested = `layer-2`. Shadow (`--shadow-floating`) only on floating elements: dropdown menus, dialogs, sheets, toasts.
- **Square corners** on buttons, fields, tiles, dialogs. Exception: tags (role tags, tag chips) are pill-shaped.
- **Fields:** `field` background, 1px bottom border `border-strong`, no other borders; label above (14 px), helper/error text below (12 px). Error state: 2px `error` outline + error text with an icon (not colour alone).
- **Buttons:** variants `primary`, `secondary` (transparent bg, 1px `border-strong` border, `text-primary`, hover `layer-hover`), `ghost`, `danger` (bg `danger`, white text). **At most one primary per view.** Heights: 40 px (default), 48 px (large, for main CTAs). Text left-aligned; an icon, if any, on the right. No "→" in labels.
- **Spacing:** 8 px grid. Allowed steps (Tailwind units): `0.5` (2px), `1` (4), `2` (8), `3` (12), `4` (16), `6` (24), `8` (32), `10` (40), `12` (48), `16` (64).
- **Focus:** `outline: 2px solid var(--focus); outline-offset: -2px` on buttons, fields, tiles, links in nav. Always visible on keyboard focus (`:focus-visible`).
- **Motion:** only in response to the user (dialog/sheet open, toast, menu). 110 ms for small elements, 240 ms for dialog/sheet, `cubic-bezier(0.2, 0, 0.38, 0.9)`. Under `prefers-reduced-motion: reduce` → no transitions.
- **No** ALL CAPS labels, no eyebrow labels above headings, no gradients, no hover lift animations on cards.
- **Breakpoints:** keep Tailwind defaults. Content max width 1312 px, left-aligned with horizontal padding 16 px (mobile) / 32 px (lg+).

### Colour tokens

Define semantic CSS variables in `:root` / `[data-theme="light"]` and `[data-theme="dark"]`, set `color-scheme` per theme (native controls and scrollbars follow), and map them in Tailwind v4 with `@theme inline` (e.g. `--color-background: var(--background)` → `bg-background`). Dark variant: `@custom-variant dark (&:where([data-theme=dark], [data-theme=dark] *));` (should rarely be needed).

| Token | Light (Gray 10 based) | Dark (Gray 100 based) | Contrast notes |
|---|---|---|---|
| `background` | `#F4F4F4` | `#161616` | |
| `layer` | `#FFFFFF` | `#262626` | |
| `layer-hover` | `#E8E8E8` | `#333333` | |
| `layer-2` | `#F4F4F4` | `#393939` | |
| `field` | `#F4F4F4` (on layer) / `#FFFFFF` (on background) | `#262626` / `#393939` | |
| `border-subtle` | `#E0E0E0` | `#393939` | dividers only, decorative |
| `border-strong` | `#8D8D8D` | `#8D8D8D` | light 3.3:1; dark 3.5 / 4.6 / 5.5 on field / field-on-background / page (non-text min 3:1) |
| `text-primary` | `#161616` | `#F4F4F4` | 18.1 / 13.8 on layer |
| `text-secondary` | `#525252` | `#C6C6C6` | 7.8 / 8.9 on layer |
| `text-on-color` | `#FFFFFF` | `#FFFFFF` | |
| `interactive` (primary button bg) | `#0E6FA3` | `#0E6FA3` | 5.5 with white text |
| `interactive-hover` | `#0B5A85` | `#0B5A85` | |
| `link` | `#0E6FA3` | `#4DB0E3` | 5.0 on `#F4F4F4` / 6.2 on layer |
| `focus` | `#1494D2` | `#1494D2` | 3.1–3.4 / 4.5 (non-text) |
| `shell` (top bar) | `#113B60` | `#113B60` | white text 11.6 |
| `shell-text-muted` | `#C2D3E3` | `#C2D3E3` | 7.6 on shell |
| `shell-active` (active nav underline) | `#1494D2` | `#1494D2` | 3.4 on shell |
| `error` (error **text** and outlines only) | `#DA1E28` | `#FF8389` | 5.0 / 6.4 |
| `danger` (danger button bg, white text) | `#DA1E28` | `#DA1E28` | white text 4.9; `error` in dark would give only 2.4 |
| `success` | `#198038` | `#42BE65` | verify ≥ 4.5 for text use in Stage 5 |

SoftArt brand: accent `#1494D2`, alternative `#113B60`. White text on `#1494D2` is only 3.4:1, so `#1494D2` is **never** a background for normal-size text. Buttons and links use the darker `#0E6FA3`.

`--shadow-floating`: light `0 2px 6px rgb(0 0 0 / 0.3)`, dark `0 2px 6px rgb(0 0 0 / 0.6)`.

### Role tags

Pill, 24 px high, 12–14 px text, always with the role label (never colour alone). No blue families (blue = actions).

| Role | Light bg / text | Dark bg / text | Contrast |
|---|---|---|---|
| owner | `#161616` / `#FFFFFF` | `#FFFFFF` / `#161616` | 18.1 |
| backend | `#A7F0BA` / `#044317` | `#044317` / `#A7F0BA` | 8.7 |
| frontend | `#E8DAFF` / `#491D8B` | `#491D8B` / `#E8DAFF` | 8.7 |
| pm | `#FFD6E8` / `#740937` | `#740937` / `#FFD6E8` | 8.7 |
| qa | `#9EF0F0` / `#004144` | `#004144` / `#9EF0F0` | 8.8 |
| designer | `#E5E0DF` / `#3C3838` | `#3C3838` / `#E5E0DF` | 8.9 |

Content tags (tool tags) use a neutral tag style (`layer-2` bg, `text-primary`), so they are visibly different from role tags. Tags placed directly on the page background (tool detail, form chips) use `bg-layer` + `border-border-subtle` instead, because `layer-2` (`#F4F4F4`) equals the light page background and the tag would be invisible.

### Typography

`next/font/google` → `IBM_Plex_Sans`, subsets `latin` + `cyrillic`, weights 300, 400, 600, `display: swap`, exposed as a CSS variable. `<html lang="bg">`.

**Verify Bulgarian forms in Stage 1:** render „дълъг вълк, щастие, юни“ once with `lang="bg"` and once with `lang="ru"`; the д, л, в, ж, щ, ю glyphs must differ. If they do not (Google Fonts subset may drop `locl`), load the font locally from IBM's official npm package with `next/font/local` and repeat the check.

| Style | Size / line height | Weight | Use |
|---|---|---|---|
| `helper` | 12 / 16 | 400 | helper and error text under fields |
| `body-compact` | 14 / 18 | 400 | UI text, labels, buttons, table cells, nav |
| `body` | 16 / 24 | 400 | descriptions, markdown, paragraphs (max 70ch) |
| `heading-01` | 16 / 22 | 600 | tile titles, dialog titles |
| `heading-02` | 20 / 28 | 400 | section headings |
| `heading-03` | 28 / 36 | 400 | page titles |
| `heading-04` | 32 / 40 (28 / 36 on mobile) | 300 | dashboard greeting only |

Large headings are Regular/Light, not bold (Carbon trait). Sentence case everywhere.

### Copy (Bulgarian UI vocabulary)

One verb per action through the whole flow.

| Action | Button | Toast |
|---|---|---|
| Create tool | „Добави инструмент“ | „Инструментът е добавен.“ |
| Edit tool | „Запази промените“ | „Промените са запазени.“ |
| Delete tool | „Изтрий“ (danger) | „Инструментът е изтрит.“ |
| New category (dialog) | „Добави категория“ | „Категорията е добавена.“ |
| Cancel | „Отказ“ | — |

- Delete dialog: title „Да изтрием ли „{name}“?“, body „Инструментът и снимките му ще бъдат изтрити окончателно.“, buttons „Отказ“ (secondary) + „Изтрий“ (danger). Focus starts on „Отказ“.
- Empty states (invite to act):
  - filters with no results: „Няма инструменти по тези филтри.“ + ghost button „Изчисти филтрите“;
  - no tools at all: „Още няма добавени инструменти.“ + primary „Добави инструмент“;
  - profile, no own tools: „Още нямаш добавени инструменти.“ + „Добави инструмент“.
- Errors: what happened + what to do, no apologies, no vague text. Keep the existing Bulgarian 401/403/404/422/network texts; adjust only where they break this rule.
- Theme menu: „Тема“ → „Системна“, „Светла“, „Тъмна“.
- Gender-neutral wording (Day 1 decision).

## Stages

Each stage: `/clear` → set effort → plan mode → plan review → auto mode → verification → **stop for confirmation** → commit.

### Stage 0: Playwright smoke tests (effort high, Boost off)

Scope = Day 2 spec Stage 6, with these runtime decisions:

- `e2e/` at repo root: own `package.json`, `@playwright/test`, `playwright.config.ts`, `tsconfig.json`. Chromium only. `baseURL: http://localhost:8200`. `workers: 1` (tests share the dev database). Scripts: `test`, `test:headed`, `report`.
- The stack must be running (`docker compose up -d`). The config does **not** start the app (`webServer` off); the README section says so.
- **Auth:** a `setup` project logs in once per role through the UI and saves `e2e/.auth/<role>.json` (`storageState`). `e2e/.auth/`, `test-results/`, `playwright-report/` in `.gitignore`.
- **Locators:** `getByRole`, `getByLabel`, `getByText`. No CSS classes or test IDs unless there is no accessible alternative. If a form field has no accessible label, fix the label in the app (small, in scope) instead of using a CSS locator.
- **Tests:**
  1. Login per role (6): dashboard shows the greeting and the role label.
  2. Invalid login shows the Bulgarian error.
  3. Create → find → delete (as `frontend`): create a tool named `E2E smoke {timestamp}` with the minimum required fields (no images), find it via the search filter and via a category filter, open it, delete it, confirm it is gone.
  4. Permissions: a user who is not the creator and not owner sees no edit/delete on that tool.
- **Cleanup:** the test deletes its own tool. If a run aborts, leftovers are recognisable by the `E2E smoke` prefix (note in README how to remove them).
- `CLAUDE.md`: add the host exception (one line) and how to run e2e.

Verification: `cd "D:\Web Dev\ai-tools-platform\e2e"; npm ci; npx playwright install chromium; npx playwright test` → all green; run twice in a row (no leftovers, no unique-name clash); mutation check: break one assertion (e.g. the expected role label) → test fails.

Commit: `test: Playwright smoke tests (host e2e/)`

### Stage 1: foundation (effort medium, Boost off)

- First inventory the current frontend: layout, header, shared components, how pages style things today. Report briefly before changing anything.
- Tokens (above) in `app/globals.css`: CSS variables for both themes, `@theme inline` mapping, spacing/radius/shadow/motion rules, `prefers-reduced-motion`.
- `next-themes`: `attribute="data-theme"`, `defaultTheme="system"`, `enableSystem`, `disableTransitionOnChange`; `suppressHydrationWarning` on `<html>`; provider in a client component.
- IBM Plex Sans via `next/font` + the Bulgarian-forms check (above).
- shadcn init **inside the container** (`docker compose exec frontend npx shadcn@latest init`), then add `dialog`, `dropdown-menu`, `sheet`, `sonner`. Make sure it works with our PostCSS/webpack setup. Map shadcn's expected variables (`--primary`, `--background`, …) to our tokens in one place; remove its default radius.
- Base components in `components/ui/`: `Button` (4 variants, 2 sizes), field styles for `Input`/`Textarea`/`Select` (+ label, helper, error), `Tag` (role + neutral variants), `Tile` (static + clickable). `<Toaster />` in the root layout (toasts survive client navigation).
- A temporary dev-only page is allowed for checking components and the font; delete it before the commit.

Verification: `lint` + `typecheck`; existing pages still work (Playwright green); manual: toggle theme by changing the OS setting → page follows; no white flash on reload in dark; Bulgarian forms visible; grep for raw colours in components returns nothing. Run it **inside the container**, where the paths are `app` and `components` (not `frontend/app`: with repo-root paths the grep silently matches nothing). BusyBox `grep` has no `--exclude`, so filter with a pipe; only `globals.css` may contain hex or `rgb(`:
```bash
docker compose exec frontend grep -rnE "(zinc|gray|slate|neutral|stone|red|blue|sky|green|amber|emerald|rose)-[0-9]{2,3}" app components
docker compose exec frontend sh -c 'grep -rnE "#[0-9a-fA-F]{3,8}\b|rgb\(" app components | grep -v "app/globals.css"'
```
Both must print nothing. Do not trust an empty result until the command has been seen to find a match once (e.g. temporarily search for a word that exists).

Commit: `feat: design tokens, theming and base UI components`

### Stage 2: app shell and navigation (effort medium, Boost off)

- **Top bar** (48 px, `shell` colour): platform name „AI инструменти“ (link to dashboard), nav links, user menu on the right. Active link: white text + 2px `shell-active` underline + `aria-current="page"`.
- **Nav config** in `lib/navigation.ts`: `{ href, label, roles?: Role[] }`; no `roles` = everyone. Items: „Табло“ `/dashboard`, „Инструменти“ `/tools`, „Потребители“ `/users` (`['owner']`). One source for desktop and mobile.
- **User menu** (DropdownMenu): trigger = user name; items: name, email and role tag (non-interactive header), „Профил“ `/profile`, „Тема“ (radio group: Системна / Светла / Тъмна), „Изход“. Keep the Day 1 live bg-BG clock in the top bar on `lg+` only; the user ID moves into the menu header.
- **Mobile (< lg):** menu button (`aria-label="Меню"`, `aria-expanded`) opens a Sheet from the left with the same nav items, the theme choice, „Профил“, „Изход“. The sheet closes on navigation.
- Skip link „Към съдържанието“ as the first focusable element; `<main id="main">`.
- Logged-out state (login page): top bar with the platform name only.

Verification: lint + typecheck + Playwright green; manual checklist: each role sees the right items (owner sees „Потребители“, others don't); Tab order: skip link → logo → nav → user menu; Escape closes menu/sheet and returns focus to the trigger; 375 px: no horizontal scroll; theme switch works from both menus and persists after reload.

Commit: `feat: app shell, role-based navigation, theme switch`

### Stage 3: backend + Profile and Users pages (effort medium, **Boost on**)

Backend:
- `GET /api/users` (`auth:sanctum`), `UserPolicy::viewAny` → owner only, attached with route `->can()` (Day 2 pattern: 403 before anything else). Returns `UserResource` collection (`id, name, email, role`), ordered by name. No pagination (internal team; backlog note if it grows beyond ~100).
- `GET /api/tools?mine=1`: only tools where `user_id` = current user; combinable with the other filters (AND); validated as boolean; absent/`0` = no effect.
- Tests: owner 200 + exact shape; each other role 403; guest 401; no sensitive fields (password, remember token, 2FA columns); `mine=1` returns only own tools, combines with `search`/`category`; invalid `mine` → 422. Mutation-check the policy test.

Frontend:
- `/profile`: heading „Профил“, name, email, role tag; section „Моите инструменти“ using `mine=1` with the same tiles and pagination as `/tools`; empty state from the copy table.
- `/users` (owner): heading „Потребители“, Carbon-style table (header row on `layer-2`, row dividers `border-subtle`, no zebra): Име, Имейл, Роля (role tag). On < md: stacked list (name, email, tag per row). Non-owner opening `/users` directly → existing Bulgarian 403 view (from the API response, not only a client check).
- Update `lib/types.ts`.

Verification: backend tests green (count before/after in the report); lint + typecheck; manual: owner sees the list; `elena@frontend.local` opening `/users` sees 403; profile shows only own tools.

Commit: `feat: users list for owner, own-tools filter, profile page`

### Stage 4: redesign of existing screens (effort medium, Boost off)

- **Dashboard:** greeting „Здравей, {name}!“ (`heading-04`) with the role tag next to it; primary button „Добави инструмент“; section „За твоята роля“ (up to 6 tiles from `?role={my role}`, link „Всички за ролята“ → `/tools?role=…`); section „Последно добавени“ (up to 6, link „Всички инструменти“). Review the Day 1 role buttons: keep those that lead to real pages, remove placeholders. Empty states per section.
- **Tools list:** grid of clickable tiles (1 col < md, 2 cols md, 3 cols lg+). Tile: name (`heading-01`), description clamped to 2 lines (`text-secondary`), category as text, role tags (max 3 + „+N“). The whole tile is one link (no nested interactive elements). Toolbar: search always visible; on < lg the selects collapse behind a secondary button „Филтри“ with the active count, e.g. „Филтри (2)“; „Изчисти филтрите“ when any filter is active. Primary „Добави инструмент“ in the page header. Restyle pagination. URL stays the source of truth (Day 2).
- **Tool detail:** text column max 70ch; images gallery; actions: „Редактирай“ (secondary) and „Изтрий“ (danger ghost) → delete **alertdialog** (shadcn `AlertDialog`: `role="alertdialog"`, no close on overlay click, focus starts on „Отказ“; copy table), focus returns to the trigger on cancel; toast after delete + redirect to `/tools`.
- **Form (new/edit):** Carbon fields; category select + ghost button „Нова категория“ → **dialog** with one field and „Добави категория“ / „Отказ“; on success the new category is selected and a toast shown; 422 errors shown inside the dialog. Tag chips as neutral dismissible tags (accessible remove button „Премахни {tag}“). Image previews as square thumbnails. Buttons: primary „Добави инструмент“ / „Запази промените“, secondary „Отказ“. Toast after save; keep the double-submit guard.
- **Error, 403, 404, loading views:** restyle with tokens; loading may use skeleton tiles.
- **Login page:** restyle (single centred column, max 400 px, platform name, form, Bulgarian errors unchanged).

Verification: lint + typecheck + Playwright green (update selectors only if accessible names changed, and say which); the two colour greps from Stage 1 print nothing; manual checklist at 375 / 768 / 1280 px in both themes: dashboard, list (filters collapse), detail, delete dialog, form + category dialog, toasts appear with the right verb.

Commit: `feat: redesign dashboard, tools screens and dialogs`

### Stage 5: quality pass (effort medium, Boost off)

- `@axe-core/playwright` in `e2e/`: scan login, dashboard, tools list, tool detail, new-tool form, profile, users (owner) in **light and dark** (`page.emulateMedia({ colorScheme })` with the system theme). Fail on `serious` and `critical`.
- Playwright: owner sees „Потребители“ in the nav; `frontend` does not, and `/users` shows the 403 view; theme choice persists after reload.
- Screenshots project (not part of the default run): the main pages at 375 and 1280 px in both themes → `e2e/screenshots/` (gitignored).
- Manual: full keyboard walkthrough (login → add tool → filter → delete) without a mouse; `prefers-reduced-motion` on → no transitions; zoom 200 % → no lost content.
- Fix what is found. If time runs short: axe + keyboard are mandatory, screenshots go to the backlog.

Verification: all e2e green including axe; report of issues found and fixed.

Commit: `test: accessibility checks and role navigation e2e`

## Out of scope today (backlog)

Category admin (owner), password change, avatars, Carbon icons, custom breakpoints, skeletons everywhere, visual regression testing.

## CLAUDE.md additions (short, at the stage that introduces them)

- Stage 0: e2e runs on the host (`e2e/`), the only host npm exception; stack must be up.
- Stage 1: UI rules → this spec's "Design system" section; components use semantic tokens only; at most one primary button per view.
- Stage 3: `GET /api/users` owner-only; `mine` filter.
