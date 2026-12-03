# Day 2 spec: AI tools management (models, API, form, list with filters)

Status: approved for implementation. Decisions below are final unless a stage hits a real blocker; in that case stop and report instead of improvising.

## Goal

Any logged-in user can add an AI tool, assign it to categories, recommended roles and tags, attach screenshots, and browse all tools on a list page filtered by role, category, name and tag. Creators (and the `owner` role) can edit and delete their tools.

## Acceptance criteria (end of day)

1. A logged-in user of any role can create a tool through the form with all fields below; validation errors show in Bulgarian next to the field.
2. `/tools` lists tools with working filters (role, category, tag, name search), combinable, reflected in the URL query string, with pagination.
3. `/tools/{id}` shows the full tool: markdown rendered safely, screenshots, categories, roles, tags, creator.
4. Edit and delete are possible only for the creator or a user with role `owner` (enforced by a Laravel Policy; the UI only hides buttons).
5. Screenshots upload, display, and get removed from disk when removed from the tool or when the tool is deleted.
6. All backend feature tests pass; lint and type-check pass on the frontend.

## Decisions

| Topic | Decision | Why |
|---|---|---|
| Roles | Keep `App\Enums\Role` as the single source of truth. No `roles` table. Tool ↔ role via table `tool_roles (tool_id, role)`. | Roles are fixed and already used by auth; a second source would drift. |
| Categories | Table + many-to-many. A tool needs **at least 1** category. Any logged-in user can create a category inline from the form. | Tasks require "choose/add category"; many-to-many per the theory. |
| Tags | Free-form, created on the fly when a tool is saved (`firstOrCreate` by slug). Optional, max 10 per tool. | Tags are lightweight and user-driven; categories are the curated axis. |
| Recommended roles | Checkboxes for all 6 roles, **at least 1** required. | Six fixed options → checkboxes are simpler and more accessible than a multiselect library. |
| Creator | `tools.user_id`, nullable, `nullOnDelete`. Shown on the detail page. | Covers "user ↔ tool"; tools survive user removal. |
| Text fields | `description` = plain text (short, shown on cards). `usage` and `examples` = Markdown. | Covers "how to use", "real examples" and "documentation (markdown)"; example links live inside `examples`. |
| Links | `url` required, `documentation_url` optional; both validated as `url:http,https`. | Blocks `javascript:` and other schemes that become XSS when rendered as `href`. |
| Markdown rendering | `react-markdown` **without** `rehype-raw` (raw HTML not rendered); external links get `target="_blank" rel="noopener noreferrer"`. | Safe by default; no HTML sanitizer needed. |
| Images | Table `tool_images`. Max 5 per tool, each ≤ 5 MB, `jpg, jpeg, png, webp` only (**no SVG**: it can carry scripts). Stored on the `public` disk under `tools/{tool_id}/`. | Screenshot requirement; SVG excluded for security. |
| Serving images | Nginx `location /storage/` with `alias` to `storage/app/public/`. **Do not rely on `storage:link`** (symlinks on Windows bind mounts are unreliable). Fall back to `storage:link` only if the alias is impossible with the current mounts, and report it. | Windows + Docker bind mount gotcha. |
| Write API shape | Create: `POST /api/tools` as `multipart/form-data` (fields + `images[]`). Update: `POST /api/tools/{tool}` with `_method=PUT`, multipart, plus `remove_image_ids[]`. Each write in one DB transaction; files written before commit are deleted if the transaction fails, files to remove are deleted after commit. | One atomic form submit; PHP does not parse multipart bodies on real `PUT`. |
| Authorization | `ToolPolicy`: `viewAny`/`view`/`create` → any authenticated user; `update`/`delete` → creator or `owner`. Controllers use `authorize`/`can` middleware only, no inline role checks. | Backlog P1 item; its trigger is now. |
| JSON format | `JsonResource::withoutWrapping()` in `AppServiceProvider`, remove per-resource `$wrap = null`. Paginated lists keep Laravel's `{ data, links, meta }` (accepted exception). | Backlog P1 quick win. |
| Tool detail permissions | `ToolResource` includes `can: { update, delete }` computed from the policy for the current user. | Frontend shows buttons without duplicating rules. |
| Name uniqueness | `tools.name` unique (default `utf8mb4_unicode_ci` collation makes it case-insensitive). Same for category and tag names/slugs. | Prevents duplicate tools. |
| Filtering | Server-side on `GET /api/tools`: `search` (name, `LIKE` with `%`/`_` escaped), `role`, `category` (slug), `tag` (slug). One value per filter, filters combine with AND. Sorted newest first, 12 per page. | Simple, shareable URLs, works with pagination. |
| Delete | Hard delete with file cleanup (no soft deletes today). | YAGNI; no moderation flow yet. |
| Roles for the frontend | New `GET /api/roles` → `[{ value, label }]` from the enum; frontend stops hard-coding role labels where it can. | Small step toward the "shared types" backlog item. |

Out of scope today: approval/moderation, ratings, difficulty levels, video resources, OpenAPI types, CI. The schema must not block them (plain additive migrations later).

## Data model

```
tools
  id
  user_id            FK users, nullable, nullOnDelete
  name               string(120), unique
  url                string(2048)
  documentation_url  string(2048), nullable
  description        string(1000)          -- plain text
  usage              text                  -- markdown, required
  examples           text, nullable        -- markdown
  timestamps

categories      id, name string(60) unique, slug string(80) unique, timestamps
category_tool   category_id FK cascade, tool_id FK cascade, PK(category_id, tool_id)
tags            id, name string(40) unique, slug string(60) unique, timestamps
tag_tool        tag_id FK cascade, tool_id FK cascade, PK(tag_id, tool_id)
tool_roles      tool_id FK cascade, role string(20), PK(tool_id, role), index(role)
tool_images     id, tool_id FK cascade, path string, original_name string, size unsigned int,
                sort_order unsigned smallint default 0, timestamps
```

Models: `Tool` (belongsTo user as `creator`, belongsToMany categories/tags, hasMany `ToolRole` and `ToolImage`), `Category`, `Tag`, `ToolRole` (cast `role` → `Role`), `ToolImage` (accessor `url` via `Storage::disk('public')->url()`).

Slugs: generated server-side with `Str::slug` (Cyrillic is transliterated, which is fine for URLs). If two names give the same slug, validation rejects the second as a duplicate.

## API

All routes under `auth:sanctum`.

| Method | Path | Notes |
|---|---|---|
| GET | `/api/tools` | Filters + pagination, list resource (no `usage`/`examples`, first image only) |
| POST | `/api/tools` | Multipart create, `StoreToolRequest` |
| GET | `/api/tools/{tool}` | Full `ToolResource` incl. `can` |
| POST | `/api/tools/{tool}` (`_method=PUT`) | Multipart update, `UpdateToolRequest` |
| DELETE | `/api/tools/{tool}` | 204, deletes files |
| GET | `/api/categories` | All, sorted by name, with `tools_count` |
| POST | `/api/categories` | `{ name }` → 201 with the category; 422 if duplicate |
| GET | `/api/tags` | All, sorted by name (for filter dropdown) |
| GET | `/api/roles` | `[{ value, label }]` |

Validation (both requests; messages in Bulgarian via `lang/bg` or `messages()`):

- `name` required, string, max 120, unique (ignore self on update)
- `url` required, `url:http,https`, max 2048
- `documentation_url` nullable, `url:http,https`, max 2048
- `description` required, string, max 1000
- `usage` required, string, max 20000
- `examples` nullable, string, max 20000
- `category_ids` required array min 1; each `exists:categories,id`
- `roles` required array min 1; each `Rule::enum(Role::class)`
- `tags` nullable array max 10; each string, max 40 (trimmed, empty dropped, duplicates collapsed by slug)
- `images` nullable array; each `image`, `mimes:jpg,jpeg,png,webp`, max 5120 KB; total images after the change ≤ 5
- `remove_image_ids` (update only) nullable array; each must belong to this tool

Upload limits must match in all layers: PHP `upload_max_filesize=5M`, `post_max_size=30M`, `max_file_uploads=10` (ini file in the backend image), Nginx `client_max_body_size 30m`. Defaults (2M / 8M / 1M) would break uploads with confusing errors.

## Frontend

Pages (all client-guarded like `/dashboard`, UI text in Bulgarian):

- `/tools`: filter bar (search input with debounce ~300 ms, selects for role / category / tag, "Изчисти филтрите"), state in URL query string, cards (first image, name, description, category and role badges), pagination, empty state, button „Добави инструмент“.
- `/tools/new` and `/tools/[id]/edit`: one shared `ToolForm` component. Fields: name, link, documentation link, description, how to use (markdown textarea), real examples (markdown textarea, optional), categories (checkboxes + inline „Нова категория“ input that calls `POST /api/categories` and auto-selects it), recommended roles (checkboxes), tags (text input, Enter or comma creates a chip, removable), screenshots (file input, previews, remove; on edit also existing images with remove). Client-side checks for type/size/count mirror the backend; backend 422 errors map to fields.
- `/tools/[id]`: full view, rendered markdown, image gallery, links open in new tab, edit/delete buttons when `can.update`/`can.delete`; delete asks for confirmation (in-page confirm, not `window.confirm`).
- Dashboard: placeholder buttons link to `/tools` and `/tools/new`. Header: link „Инструменти“.

`lib/api.ts` must support `FormData` bodies: do not set `Content-Type` (the browser sets the boundary), keep credentials, CSRF header and the 419 retry. Images: plain `<img>` with the absolute URL from the API (`APP_URL` must be `http://localhost:8201`).

Types in `lib/types.ts`: `Tool`, `ToolListItem`, `Category`, `Tag`, `ToolImage`, `Paginated<T>`.

## Stages

Each stage: new Claude Code session, plan mode first, stop after verification and wait for confirmation, then commit.

### Stage 0: slim down root CLAUDE.md (effort: medium)
- Keep rules, commands, gotchas and one-line decisions. Move long explanations (auth flow details, environment story) to `docs/` files and link them.
- Target: roughly half the current size or less, nothing lost (moved, not deleted).
- Verify: diff review; every removed paragraph exists in a `docs/` file.
- Commit: `docs: slim down CLAUDE.md, move details to docs/`

### Stage 1: data model (effort: high)
- Migrations, models, relations, casts, factories for all tables above.
- `withoutWrapping()` global switch, remove per-resource `$wrap = null`, existing tests stay green.
- Seeders: `CategorySeeder` (e.g. Code assistants, Chat and writing, Design and images, Testing and QA, Product and docs, Data and analytics) and `ToolSeeder` with ~8 real tools (ChatGPT, Claude, GitHub Copilot, Cursor, Figma AI, Midjourney, Notion AI, Testim or similar) with categories, roles and tags, no images. Both idempotent, both refuse production like `UserSeeder`.
- Tests: relations, cascade deletes, `ToolRole` casts to `Role`.
- Verify: `migrate:fresh --seed` works twice in a row; full test suite green.
- Commit: `feat: AI tools data model, seeders`

### Stage 2: API without images (effort: high)
- Form requests, `ToolPolicy`, `ToolController`, `CategoryController`, `TagController`, `RoleController`, resources, filters, routes.
- Feature tests at least for: guest gets 401 everywhere; each role can create; validation (incl. `javascript:` URL rejected, empty roles/categories rejected, duplicate name); tags created on the fly and deduplicated; filters each alone and combined; LIKE wildcards escaped; non-creator non-owner gets 403 on update/delete; `owner` can edit others' tools; `can` flags correct.
- Mutation-check the policy tests (temporarily break the policy, confirm tests fail).
- Commit: `feat: tools CRUD API with policy and filters`

### Stage 3: image uploads (effort: medium)
- PHP ini + Nginx body size, Nginx `/storage/` alias, multipart create/update, `remove_image_ids`, file cleanup on remove and on tool delete, transaction-safe file handling.
- Tests with `Storage::fake('public')`: upload stored, SVG rejected, > 5 MB rejected, 6th image rejected, removed image deleted from disk, tool delete removes the folder, failed transaction leaves no orphan files.
- Verify manually: upload a ~4 MB image via `curl.exe`; open its URL in the browser.
- Commit: `feat: tool screenshots upload`

### Stage 4: frontend list and detail (effort: medium)
- `lib/types.ts`, `lib/api.ts` FormData support, `/tools`, `/tools/[id]`, header and dashboard links, `react-markdown`.
- Verify: filters change the URL and results; back/forward restores filters; markdown with `<script>` and `[x](javascript:alert(1))` renders harmlessly; lint + type-check.
- Commit: `feat: tools list with filters and detail page`

### Stage 5: frontend form (effort: medium)
- `ToolForm`, `/tools/new`, `/tools/[id]/edit`, inline category creation, tag chips, image previews, delete with confirmation, 422 mapping.
- Verify in the browser as two different users: create with images, edit (add/remove image, change roles), try editing another user's tool as non-owner (no buttons; direct URL → backend 403 handled with a Bulgarian message), delete as owner.
- Commit: `feat: tool create/edit form`

### Stage 6 (stretch): Playwright smoke tests
- Only if time remains. Login for one role, create a tool, find it via a filter, delete it.
- Commit: `test: playwright smoke tests for tools`

## Update CLAUDE.md at the end
Add one-line entries for the decisions in the table above and the upload-limit gotcha.
