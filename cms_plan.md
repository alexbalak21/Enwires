# Plan: the block-based CMS, rebuilt with Flask, PostgreSQL, Vue 3 and Tailwind CSS

A portfolio demo, ported from the PHP CMS built for Enwires (version 3.0).

---

## 0. In one page

**Goal.** Re-implement the CMS as a modern Python and TypeScript application that a recruiter or client can open in a browser, log into with one click, and use in two minutes: build a page from blocks, translate it, preview it on a phone, break it, and restore it from history.

**Stack.** Flask 3 + SQLAlchemy 2 + PostgreSQL 16 (API, public site, background tasks) and Vue 3 + TypeScript + Vite + Pinia + Tailwind CSS 4 (admin SPA).

**Key decisions (details in section 4).**

| Decision | Choice | Why |
|---|---|---|
| Public site rendering | Server-side with Jinja templates, served by Flask | SEO, speed, simple caching, and it mirrors how the original works |
| Admin | Vue 3 single-page app talking to a JSON API | Showcases the front-end skills |
| Block data | PostgreSQL, tree of blocks + JSONB fields + per-language texts | Showcases real Postgres features (JSONB, GIN, recursive CTEs, LISTEN/NOTIFY) |
| Live preview | iframe fed by an API that renders the same Jinja templates | One renderer, no duplicated logic |
| Demo safety | Shared sandbox reset every hour, upload and rate limits, no script execution | Public admin panel with write access needs guardrails |
| Content | Fictional brand and free images | The Enwires copy, logos and photos belong to the client |

**Size.** About 11 weeks full-time, or about 5 weeks for a cut-down MVP (section 15). I'd ship the MVP first and add the rest as separate releases.

**What makes it a good portfolio piece** (not just a port): typed API with OpenAPI docs, a test suite including contract fuzzing and an XSS corpus, one-command Docker setup, CI, a live demo that resets itself, architecture decision records, and a short case study.

---

## 1. What the existing app does (analysis)

The PHP 3.0 release is roughly 12,000 lines (101 PHP files, 6 JS files): `includes/` about 3,900 lines of core logic, `admin/` about 5,200 lines of screens, about 2,400 lines of admin storage code, and about 2,000 lines of admin JavaScript. Content lives in JSON files (`content/structure.json` plus one `{lang}.json` per language), and there is no database.

### 1.1 Feature inventory and where each one goes

| Area | What it does today (PHP) | Python version |
|---|---|---|
| **Pages and routing** | `pages.json` registry, slugs per language, draft / published / archived, built-in system pages, reserved slugs, router with legacy redirects, language prefixes, canonical lowercase and trailing-slash rules, `sitemap.xml`, 404 page | `pages`, `page_slugs` tables; a catch-all Flask route; same rules |
| **Redirects** | manual and automatic 301/302 (on slug change or archive), loop and duplicate checks, "test an address" tool | `redirects` table, same validation |
| **Blocks** | block types in code (hero, page-intro, divider, text-stat, card-list, figure, image-strip, steps, contact-form, cta, video, html, reusable ref), each with fields and a PHP template | Python block registry (dataclasses) + Jinja templates |
| **Field types** | text, textarea, select, checkbox, link, image, gallery, repeater, video, html, color, blocks (slot) | Same set, as Pydantic/Marshmallow schemas and Vue field components |
| **Shared vs translated split** | layout choices, images and links stored once; texts stored per language; English is the fallback for blanks | `blocks.shared` JSONB + `block_texts(block_id, lang)`; same resolve and fallback algorithm |
| **Nested blocks** | a slot field holds child blocks (3 levels), texts keyed by block id | `blocks.parent_id` + `slot` columns, recursive CTE |
| **Page builder** | list of blocks, add / move / duplicate / delete, per-language editing, live preview with patching, SEO fields, conflict detection (`rev`) | Vue builder; optimistic concurrency with a `version` column |
| **Block library** | master-detail list with search, categories, preview at three widths, short/long sample text, option controls | Vue library screen |
| **Custom blocks (presets)** | four preset layouts with options | Presets as JSON + Jinja macros |
| **Block designer** | a block is a tree of elements (box, heading, text, button, image, video, html, slot, repeat) with editable Tailwind classes, a compiled-class indicator, starters, live preview | Vue tree editor; see the CSS decision in section 4.4 |
| **Reusable blocks** | a hidden "library" page whose blocks can be referenced from any page | `ref` block type pointing at a library block |
| **Layout editor** | header (logo, wordmark, brand text, menu), footer (links, email, badge, copyright), per language | `site_settings` (shared) + `site_texts` (per language) |
| **Rich text** | allowlist sanitizer (inline policy and block policy), text styles menu, toolbar, "trusted" mode | `nh3` (Rust-based, fast) with the same policies; Vue toolbar |
| **Media** | image upload with GD re-encoding, SVG sanitizer, chunked resumable video upload, poster capture, YouTube / Vimeo click-to-load | Pillow re-encoding, defusedxml/lxml SVG allowlist, same chunked protocol |
| **Page history** | snapshot on every save (all languages), summary of changes, preview, restore (undoable), retention | `page_versions` table with JSONB snapshots |
| **Languages** | registry (en, fr, zh, ja, ko), enable / disable / reorder, justified text per language | `languages` table, same switches |
| **Page cache** | HTML saved to disk, purged on every save, rebuilt on demand, rebuild-all, HIT/MISS headers, ETag/304 | Same idea with a DB table or Redis; invalidation through LISTEN/NOTIFY |
| **Contact form** | validation, honeypot, email sending | Stored in an `inbox` table, shown in the admin (no real email in the demo) |
| **Accounts** | login, password reset by email, users CRUD | Login, roles, demo accounts; no email reset in the demo |
| **System screens** | upgrade, system check, performance, settings | `/admin/system`: health, migrations, cache, retention |
| **Security** | CSRF tokens, sanitizers, upload checks, htaccess hardening | CSRF, CSP, rate limits, validators, secure headers |

### 1.2 Ideas worth keeping exactly

1. **Structure plus texts.** Layout and structural choices are stored once; text is stored per language; blank translations fall back to English. This is the heart of the multilingual design.
2. **Blocks as data.** A block is `{id, type, shared, texts}`, and the type's definition describes its fields. The editor UI and the renderer are both generic over field definitions.
3. **Derived fields in designed blocks.** The editor fields of a designed block come from its element tree, so nothing is declared twice.
4. **Safety by allowlist.** Tags, attributes, URLs, classes and SVG elements are all allowlisted, never blocklisted.
5. **History before risk.** Every destructive action (restore, replace page) snapshots first.
6. **Cache with several invalidation guards.**

### 1.3 Things to do better in the new version

| Problem in the PHP version | Improvement |
|---|---|
| Content in JSON files rewritten on every save (locking, backups, rev hashes) | Real transactions, row-level versioning, proper constraints |
| Admin JS is two large hand-written files | Typed Vue components, stores, tests |
| No API contract | OpenAPI schema, generated TypeScript client |
| Compiled-CSS problem: a class typed in the designer only works after `npm run build:css` | Runtime Tailwind in the preview; optional server-side rebuild with the standalone CLI (section 4.4) |
| Roles are absent | `admin` / `editor` / `demo` roles |
| Tests were ad-hoc scripts | pytest + Playwright suites in CI |

### 1.4 What to leave out of the demo

PHP-specific parts (`.htaccess`, upgrade script, mailer and email settings, `lisez-moi` docs page, `create-admin.php`), real SMTP, password-reset emails, and the client's brand. See section 11 for what replaces them.

---

## 2. Scope tiers

### MVP (must exist for the demo to impress)
- Login with one-click demo accounts; light/dark admin.
- Pages manager: create, rename, slugs per language, status, noindex, duplicate, archive/restore.
- Public site served by Flask: clean URLs, language prefixes, redirects, sitemap, 404.
- Block engine with 8 block types: hero, page intro, cards list, text + number, figure, steps, call to action, contact form (stores to an inbox).
- Page builder: add, reorder (drag and drop), duplicate, delete, edit fields of all types, EN/FR tabs with fallback, live preview with device widths.
- Image upload with re-encoding.
- Page history with restore.
- Seed data, Docker Compose, CI, README with screenshots.

### Full (release 2)
- Nested blocks (slots), reusable blocks, video block with chunked upload and YouTube/Vimeo.
- Safe HTML block and text styles toolbar.
- Block library (master-detail) and custom preset blocks.
- Languages manager (including Korean), layout editor (header, footer, wordmark, SVG).
- Redirect manager with auto-redirects.
- HTML page cache with performance screen.
- Roles and audit log.

### Stretch (release 3, optional)
- Block designer (element tree with classes).
- Per-visitor sandbox workspaces.
- Full-text admin search (Postgres `tsvector`).
- Server-side Tailwind rebuild on designer save.
- Real-time collaboration hints (who else is editing this page) with LISTEN/NOTIFY and server-sent events.
- Import tool from the PHP JSON format.

### Non-goals
Multi-tenant SaaS, billing, a plugin marketplace, a WYSIWYG that edits the page in place.

---

## 3. Product decisions for a portfolio

1. **Fictional brand.** Use a made-up company (for example "Lumen Labs", a battery-materials startup; or a neutral agency) with original copy and photos from Unsplash or Pexels (check licences) or your own. Do not reuse Enwires text, logos, photos or the SOCOTEC certification mark.
2. **Check ownership.** Confirm in the contract that you may reuse the code and the architecture in a portfolio, and tell the client (a courtesy and a safeguard).
3. **Name.** Give it its own name (for example "Blockhouse CMS") and repository so it reads as your product, not a client leftover.
4. **License.** MIT or Apache-2.0 on the repository; the live demo shows sample content only.
5. **One story.** The README opens with a 90-second GIF: add a block, switch language, preview on mobile, restore a version.

---

## 4. Architecture

### 4.1 Overview

```mermaid
flowchart LR
  V[Visitor] -->|GET /fr/product| N[Nginx]
  A[Editor] -->|SPA + /api| N
  N -->|static assets, uploads| FS[(Files)]
  N --> F[Flask app gunicorn]
  F --> PG[(PostgreSQL)]
  F --> C[(Page cache table or Redis)]
  F -->|LISTEN/NOTIFY invalidate| F
  W[Worker: reset, cache rebuild, cleanup] --> PG
  subgraph Admin SPA
    VUE[Vue 3 + Pinia + Tailwind]
  end
  A --- VUE
```

- **Public site:** Flask routes render Jinja templates from the database. Pages are cached as HTML.
- **Admin SPA:** a Vue app served as static files; it talks to `/api/v1/*` (JSON, cookie session + CSRF header).
- **Preview:** `POST /api/v1/preview/render` takes an unsaved draft and returns the HTML, shown in an iframe with `srcdoc`.
- **Worker:** a small process (APScheduler or a cron container) that resets the demo, prunes versions and rebuilds the cache.

### 4.2 Repository layout (monorepo)

```
blockhouse/
├── README.md  plan.md  LICENSE  Makefile  docker-compose.yml  .env.example
├── docs/                    # architecture.md, adr/0001-*.md, api.md, screenshots/
├── backend/
│   ├── pyproject.toml       # uv or poetry; ruff, mypy, pytest config
│   ├── alembic.ini  migrations/
│   ├── app/
│   │   ├── __init__.py      # create_app(): config, extensions, blueprints, error handlers
│   │   ├── config.py  extensions.py  security.py
│   │   ├── models/          # SQLAlchemy: user, page, block, translation, media, version, redirect, settings
│   │   ├── schemas/         # request/response schemas (APIFlask / Marshmallow)
│   │   ├── services/        # business logic: pages, blocks, history, redirects, media, cache, languages
│   │   ├── blocks/          # registry.py, fields.py, presets.py, design.py, resolve.py, split.py
│   │   ├── html/            # sanitizer.py (nh3 policies), svg.py, text_styles.py
│   │   ├── api/             # blueprints: auth, pages, blocks, media, history, settings, preview, inbox
│   │   ├── public/          # catch-all route, sitemap, cache, language detection
│   │   ├── templates/       # base.html, blocks/*.html, macros, 404
│   │   ├── static/          # compiled public.css, fonts, js
│   │   └── cli.py           # flask seed, flask reset-demo, flask import-php
│   └── tests/               # unit, integration, api, security, e2e fixtures
├── frontend/
│   ├── package.json  vite.config.ts  tsconfig.json  tailwind (v4 CSS-first)
│   └── src/
│       ├── main.ts  App.vue  router.ts
│       ├── api/             # generated client + fetch wrapper (CSRF, errors)
│       ├── stores/          # auth, pages, builder, ui, library, languages
│       ├── components/      # ui/, fields/, builder/, designer/, library/, history/
│       ├── views/           # Login, Dashboard, Pages, Builder, Library, Media, History, Settings, System
│       └── composables/     # useDebounce, useDraft, useShortcuts, useTheme
├── infra/                   # nginx.conf, Dockerfile.api, Dockerfile.web, fly.toml / render.yaml
└── .github/workflows/ci.yml
```

### 4.3 Technology choices

| Layer | Choice | Notes |
|---|---|---|
| Language | Python 3.12 | Type hints everywhere; `mypy --strict` on `app/` |
| Web | Flask 3 + **APIFlask** | Flask-compatible, gives OpenAPI and Swagger UI at `/docs` |
| ORM | SQLAlchemy 2.0 (typed `Mapped[]`) + Alembic | |
| DB driver | psycopg 3 | `LISTEN/NOTIFY` support |
| Database | PostgreSQL 16 | JSONB, GIN, recursive CTE, partial unique indexes, triggers |
| Validation | Marshmallow (APIFlask) or Pydantic v2 | Pick one and stay consistent |
| Auth | Flask-Login sessions + argon2-cffi + Flask-WTF CSRF (header) | Cookie `HttpOnly`, `SameSite=Lax`, `Secure` |
| Sanitizing | `nh3` | Allowlist policies identical to the PHP ones |
| Images | Pillow | Re-encode, strip metadata, resize, WebP |
| SVG | `lxml` + allowlist (or `defusedxml`) | Port of the PHP sanitizer |
| Rate limit | Flask-Limiter (Redis or memory) | |
| Cache | table `rendered_pages` (default) or Redis | |
| Jobs | APScheduler in a separate process | Demo reset, retention, cache rebuild |
| Server | gunicorn (gthread) behind Nginx | |
| Frontend | Vue 3 (script setup, TypeScript), Vite, Pinia, Vue Router | |
| UI | Tailwind CSS 4, Reka UI (headless) or shadcn-vue, Lucide icons | Light and dark themes |
| Drag and drop | `vuedraggable` (SortableJS) | |
| Rich text | Small custom toolbar (as in the PHP app) | TipTap is an alternative but heavier |
| API client | `openapi-typescript` + `openapi-fetch` | Types generated from the Flask OpenAPI document |
| Tests | pytest, pytest-postgresql or Testcontainers, Schemathesis, Vitest, Playwright | |
| Quality | Ruff, mypy, ESLint, Prettier, pre-commit | |
| CI/CD | GitHub Actions; deploy to Fly.io, Render or Railway | |

### 4.4 The CSS question for custom blocks (important)

The PHP app compiles Tailwind ahead of time, so a class typed in the designer only works after a rebuild. For the Python version:

| Option | Behaviour | Verdict |
|---|---|---|
| A. Curated palette only | Designer offers classes that are already compiled | Simple, limiting |
| B. Runtime Tailwind in the **preview only** (`@tailwindcss/browser`) | Every class works while editing; public pages use the compiled sheet | **MVP choice**: instant feedback |
| C. Server-side rebuild | On designer save, run the standalone Tailwind CLI (shipped in the Docker image) over exported templates and update `public.css` | **Stretch**: fully solves it, and is a good talking point |

Decision: B first, C in release 3. The designer shows a badge "needs publish" for classes outside the compiled sheet until C exists.

### 4.5 Public rendering strategy (ADR-0001)

| | Jinja (server-side) | Vue SSR / SPA |
|---|---|---|
| SEO and first paint | Excellent | SPA weak; SSR adds a Node server |
| Caching | Trivial HTML cache | More moving parts |
| Complexity | Low | High |
| Showcases Vue | No (admin only) | Yes |

Choose **Jinja for the public site**, **Vue for the admin**. The README explains the trade-off; Vue's role is the product's most interactive part, where a SPA is the right tool.

---

## 5. Data model (PostgreSQL)

### 5.1 Principles
- Blocks are rows in a tree (`parent_id`, `slot`, `position`) with structure in JSONB (`shared`) and text per language in a separate table. This keeps the original shared/translated split.
- Every user-visible change goes through a service that also writes a version row.
- All ids are UUID v7 or `bigint identity`; public ids in the API are UUIDs.
- Timestamps are `timestamptz`; `updated_at` is maintained by a trigger.

### 5.2 Schema (DDL, abridged)

```sql
CREATE EXTENSION IF NOT EXISTS pgcrypto;   -- gen_random_uuid()
CREATE EXTENSION IF NOT EXISTS citext;
CREATE EXTENSION IF NOT EXISTS pg_trgm;    -- admin search (stretch)

CREATE TABLE users (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  email         citext UNIQUE NOT NULL,
  display_name  text NOT NULL,
  password_hash text NOT NULL,
  role          text NOT NULL CHECK (role IN ('admin','editor','demo')),
  is_active     boolean NOT NULL DEFAULT true,
  created_at    timestamptz NOT NULL DEFAULT now(),
  last_login_at timestamptz
);

CREATE TABLE languages (
  code        text PRIMARY KEY,              -- en, fr, zh, ja, ko
  name        text NOT NULL,                 -- native name
  prefix      text NOT NULL DEFAULT '',      -- '' for English, 'fr/' ...
  html_lang   text NOT NULL,
  enabled     boolean NOT NULL DEFAULT true,
  position    int  NOT NULL,
  justify     boolean NOT NULL DEFAULT false,
  CHECK (code <> 'en' OR enabled)            -- English is always on
);

CREATE TABLE pages (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  key         text UNIQUE NOT NULL,          -- immutable internal name: 'home', 'about_us'
  label       text NOT NULL,
  template    text NOT NULL DEFAULT 'blocks',
  status      text NOT NULL CHECK (status IN ('draft','published','archived')),
  has_url     boolean NOT NULL DEFAULT true, -- false for 404 page and the reusable-block library
  noindex     boolean NOT NULL DEFAULT true,
  is_system   boolean NOT NULL DEFAULT false,
  revision    int NOT NULL DEFAULT 1,        -- optimistic concurrency
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE page_slugs (
  page_id  uuid NOT NULL REFERENCES pages ON DELETE CASCADE,
  lang     text NOT NULL REFERENCES languages,
  slug     text NOT NULL,                    -- '' only for home
  PRIMARY KEY (page_id, lang)
);
-- two live pages cannot share an address in one language
CREATE UNIQUE INDEX page_slugs_unique ON page_slugs (lang, slug);

CREATE TABLE page_meta (
  page_id uuid NOT NULL REFERENCES pages ON DELETE CASCADE,
  lang text NOT NULL REFERENCES languages,
  title text, description text, keywords text,
  PRIMARY KEY (page_id, lang)
);

CREATE TABLE block_types (                  -- custom and designed blocks (built-ins live in code)
  key         text PRIMARY KEY,
  label       text NOT NULL,
  description text,
  kind        text NOT NULL CHECK (kind IN ('preset','design')),
  definition  jsonb NOT NULL,               -- preset options or element tree
  created_by  uuid REFERENCES users,
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE blocks (
  id         uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  page_id    uuid NOT NULL REFERENCES pages ON DELETE CASCADE,
  parent_id  uuid REFERENCES blocks ON DELETE CASCADE,   -- NULL = top level
  slot       text,                                       -- field name of the slot in the parent
  position   int  NOT NULL,
  type       text NOT NULL,                              -- built-in key or block_types.key
  shared     jsonb NOT NULL DEFAULT '{}',                -- language-independent values
  CHECK ((parent_id IS NULL) = (slot IS NULL))
);
CREATE INDEX blocks_page ON blocks (page_id, parent_id, slot, position);
CREATE INDEX blocks_shared_gin ON blocks USING gin (shared jsonb_path_ops);

CREATE TABLE block_texts (
  block_id uuid NOT NULL REFERENCES blocks ON DELETE CASCADE,
  lang     text NOT NULL REFERENCES languages,
  texts    jsonb NOT NULL DEFAULT '{}',
  PRIMARY KEY (block_id, lang)
);

CREATE TABLE page_versions (
  id         uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  page_id    uuid NOT NULL REFERENCES pages ON DELETE CASCADE,
  user_id    uuid REFERENCES users,
  created_at timestamptz NOT NULL DEFAULT now(),
  note       text,
  hash       text NOT NULL,                -- skip a version when nothing changed
  snapshot   jsonb NOT NULL                -- blocks tree + texts + meta, all languages
);
CREATE INDEX page_versions_page ON page_versions (page_id, created_at DESC);

CREATE TABLE redirects (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  from_path text NOT NULL, lang text,       -- NULL = all languages
  target_page_id uuid REFERENCES pages, target_url text,
  code smallint NOT NULL DEFAULT 301 CHECK (code IN (301,302)),
  is_auto boolean NOT NULL DEFAULT false,
  CHECK ((target_page_id IS NULL) <> (target_url IS NULL))
);
CREATE UNIQUE INDEX redirects_from ON redirects (coalesce(lang,'*'), lower(from_path));

CREATE TABLE media (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  kind text NOT NULL CHECK (kind IN ('image','svg','video')),
  filename text UNIQUE NOT NULL, original_name text,
  mime text NOT NULL, bytes bigint NOT NULL,
  width int, height int, duration_s numeric, poster_filename text,
  uploaded_by uuid REFERENCES users, created_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE site_settings (               -- header, footer, theme: one row per key
  key text PRIMARY KEY, value jsonb NOT NULL, updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE site_texts (                  -- translated header / footer texts
  key text NOT NULL, lang text NOT NULL REFERENCES languages, value jsonb NOT NULL,
  PRIMARY KEY (key, lang)
);

CREATE TABLE rendered_pages (              -- HTML cache
  page_id uuid NOT NULL REFERENCES pages ON DELETE CASCADE,
  lang text NOT NULL, year int NOT NULL,
  html text NOT NULL, etag text NOT NULL, built_at timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (page_id, lang, year)
);

CREATE TABLE inbox (                       -- contact form submissions (replaces email in the demo)
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  page_id uuid REFERENCES pages, lang text,
  name text, email text, phone text, subject text, message text,
  created_at timestamptz NOT NULL DEFAULT now(), read_at timestamptz
);

CREATE TABLE audit_log (
  id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  user_id uuid REFERENCES users, action text NOT NULL, entity text, entity_id text,
  detail jsonb, ip inet, created_at timestamptz NOT NULL DEFAULT now()
);
```

### 5.3 Postgres features this showcases
- **JSONB + GIN** for block fields and snapshots.
- **Recursive CTE** to load a page's whole block tree in one query.
- **Partial/expression unique indexes** (slug per language, case-insensitive redirects).
- **Triggers** for `updated_at` and for `NOTIFY cache_purge` on content changes.
- **LISTEN/NOTIFY** to invalidate the cache across gunicorn workers without Redis.
- **CHECK constraints** that encode business rules (English always on, tree consistency).
- **Advisory locks** (`pg_advisory_xact_lock(page)`) to serialise saves of the same page.
- (Stretch) `tsvector` full-text search over block texts; `pg_trgm` fuzzy search.

### 5.4 Loading a page (recursive CTE sketch)

```sql
WITH RECURSIVE tree AS (
  SELECT b.*, 0 AS depth FROM blocks b WHERE b.page_id = :page AND b.parent_id IS NULL
  UNION ALL
  SELECT c.*, t.depth + 1 FROM blocks c JOIN tree t ON c.parent_id = t.id WHERE t.depth < 3
)
SELECT t.*, bt.texts AS texts_lang, be.texts AS texts_en
FROM tree t
LEFT JOIN block_texts bt ON bt.block_id = t.id AND bt.lang = :lang
LEFT JOIN block_texts be ON be.block_id = t.id AND be.lang = 'en'
ORDER BY t.parent_id NULLS FIRST, t.slot, t.position;
```
The service assembles the rows into a nested structure, then applies the same resolve and fallback logic as the PHP code.

---

## 6. Backend design

### 6.1 Layers
`api (blueprints)` → `services (transactions, rules)` → `models (SQLAlchemy)`. Blueprints parse and validate; services contain logic and are the only place that opens transactions and writes history and audit rows. The block engine (`app/blocks`) is pure Python with no Flask or DB imports, so it can be unit-tested fast.

### 6.2 Block engine (port of `blocks-core.php`, `block-registry.php`, `block-design.php`)

```python
@dataclass(frozen=True)
class Field:
    name: str; label: str; type: FieldType          # text|textarea|html|select|checkbox|link|image|video|gallery|repeater|blocks|color
    options: dict[str, str] | None = None            # select
    default: Any = None
    item_fields: tuple['Field', ...] = ()            # repeater
    plain: bool = False                              # no rich-text toolbar (e.g. URLs)

@dataclass(frozen=True)
class BlockType:
    key: str; label: str; description: str; category: str
    fields: tuple[Field, ...]; template: str          # Jinja template path
    summary_field: str | None = None
```

Core functions (all pure, all with property-based tests):
- `split(draft_blocks, lang) -> (structure, texts)`: separates shared values from translated text; validates against field definitions; clamps sizes; generates ids for new blocks; recurses into slots with a global id set and depth limit.
- `resolve(block_row, texts, all_texts, depth) -> dict`: builds the editor/render value per field type.
- `apply_fallback(blocks, english_blocks, lang)`: fills blank text from English, recursing into slots, repeaters and galleries.
- `walk(tree, fn)` and `collect_ids(tree)` helpers.
- `design_clean(tree)`, `design_fields(tree)`, `design_render(tree, values)`: the element-tree engine (kinds: box, heading, text, button, image, video, html, slot, repeat), including the "texts only inside a repeat" rule.

### 6.3 Rendering
- One Jinja template per built-in block under `templates/blocks/`, using a few shared macros (band, section head, button).
- Custom preset blocks use `templates/blocks/preset_*.html`.
- Designed blocks render through `design_render()` and are marked safe once built from escaped parts.
- `render_page(page, lang, *, preview=None)` assembles header, blocks, footer and `<head>` (title, description, canonical, hreflang, robots, Open Graph).
- Jinja autoescape stays on; the only `|safe` values come from the sanitizer or the design renderer.

### 6.4 HTML safety (port of `html-core.php`)
- `nh3.clean()` with two policies: **inline** (strong, em, u, br, sup, sub, small, a[href,target], span[class from allowlist]) and **block** (headings, lists, tables, img, figure, video, source, classes, a few style properties via a CSS filter).
- URL scheme allowlist (`http`, `https`, `mailto`, `tel`, relative), `rel="noopener noreferrer"` on `_blank`.
- "Trusted mode" exists only as a server setting that is **disabled and not switchable in the demo build**.
- Test corpus: port every XSS vector used while building the PHP version, plus the OWASP cheat-sheet samples.

### 6.5 Public routing (port of `router.php`)
A catch-all route `/<path:path>` after the API and static routes:
1. Normalise path (collapse slashes, reject `..`, lowercase check).
2. Detect an enabled language prefix (`/fr/...`); otherwise English.
3. Canonical rules: no trailing slash (except language roots), lowercase.
4. Find a **published** page whose slug matches in that language; else look up a redirect; else 404 with the translated 404 page and a real 404 status.
5. Cache: serve `rendered_pages` if fresh (HIT) and send ETag/304.
6. Special paths: `/sitemap.xml`, `/robots.txt`, `/set-lang`.
7. English root `/` applies language detection (cookie, then `Accept-Language`) before cache.

### 6.6 Page cache
- Key: page, language, current year, host.
- Never cached: query strings, POST, drafts, previews, 404s, admin.
- Invalidation: every content write commits, then `NOTIFY cache_purge` (payload: page id or `*`); each worker listens on a background thread and deletes rows or clears memory.
- Safety net: compare `built_at` with `max(updated_at)` of pages/blocks/settings.
- "Rebuild all" is an API call that renders every published page in every language and stores it.

### 6.7 Media
- **Images:** accept JPEG/PNG/WebP/GIF; verify with Pillow, re-encode, strip metadata, cap dimensions, generate a WebP variant and thumbnails; random file names.
- **SVG:** parse with `lxml`, keep only allowlisted elements and attributes, drop scripts, event handlers, external references, and `<a>`; reject DOCTYPE.
- **Video:** chunked, resumable upload protocol (init / chunk / finish / poster), magic-byte validation (`ftyp`, EBML), disk-space check, size cap, safe naming; served by Nginx with `Content-Type` allowlist; poster captured in the browser.
- **Embeds:** YouTube and Vimeo parsers with strict regexes (reject look-alike domains), privacy mode, click-to-load.
- Uploads go to a volume (`/data/uploads`) in Docker; in the cloud demo use the platform volume or S3-compatible storage with a signed-URL option (stretch).

### 6.8 History
- `history.snapshot(page)` serialises blocks, texts and meta for all languages; `hash` avoids duplicate versions.
- Called inside the same transaction as every save.
- `history.diff(old, new)` gives the summary text ("1 block added, 2 edited (EN, FR)").
- `history.restore(page, version)` snapshots the current state first, applies the old one, snapshots again.
- Retention job: keep the newest 10, then by age and count.

### 6.9 Auth and security
- Argon2 password hashing; session cookie `HttpOnly`, `SameSite=Lax`, `Secure` in production; CSRF token in a header for all unsafe API calls; login rate limit and lockout.
- Roles: `admin` (everything), `editor` (content and media), `demo` (content within limits; no user, security or language-structure changes).
- Security headers via Flask-Talisman or manual: CSP (script-src self; the preview iframe uses `srcdoc` with a sandbox), `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`.
- Everything validated at the schema boundary; all SQL through SQLAlchemy; uploads never executed.

### 6.10 API surface (`/api/v1`, JSON, OpenAPI at `/docs`)

| Group | Endpoints |
|---|---|
| Auth | `POST /auth/login` · `POST /auth/logout` · `GET /auth/me` · `POST /auth/demo-login` |
| Pages | `GET/POST /pages` · `GET/PATCH/DELETE /pages/{id}` · `POST /pages/{id}/duplicate` · `POST /pages/{id}/archive` · `POST /pages/{id}/restore` · `POST /pages/replace-content` · `GET /pages/{id}/used-by` |
| Blocks | `GET /pages/{id}/content?lang=` · `PUT /pages/{id}/content` (draft → structure + texts; body includes `revision`) |
| Block types | `GET /block-types` · `GET/POST/PATCH/DELETE /block-types/{key}` (custom and designed) |
| Preview | `POST /preview/render` (draft blocks, lang, page → HTML) · `GET /block-types/{key}/sample` |
| History | `GET /pages/{id}/versions` · `GET /pages/{id}/versions/{vid}` · `POST /pages/{id}/versions/{vid}/restore` |
| Media | `GET /media` · `POST /media/images` · `POST /media/videos/init|chunk|finish|poster` · `DELETE /media/{id}` |
| Redirects | `GET/POST /redirects` · `DELETE /redirects/{id}` · `GET /redirects/test?path=` |
| Languages | `GET /languages` · `PUT /languages` |
| Site layout | `GET/PUT /site/layout?lang=` |
| Cache | `GET /system/cache` · `POST /system/cache/purge` · `POST /system/cache/rebuild` |
| Inbox | `GET /inbox` · `PATCH /inbox/{id}` · `DELETE /inbox/{id}` |
| System | `GET /system/health` · `GET /system/info` · `GET /audit` |
| Public (non-API) | `GET /<path>` · `POST /<path>` (contact form) · `GET /sitemap.xml` · `GET /robots.txt` |

Concurrency: `PUT /pages/{id}/content` carries the page `revision`; a mismatch returns `409` with the server's version so the UI can offer "reload" or "overwrite".

---

## 7. Frontend design (Vue 3 admin)

### 7.1 Structure
- **Router:** `/login`, `/` (dashboard), `/pages`, `/pages/:id/edit?lang=`, `/pages/:id/history`, `/library`, `/designer/:key?`, `/media`, `/redirects`, `/inbox`, `/settings`, `/system`.
- **Pinia stores:** `auth`, `pages`, `builder` (draft blocks, dirty flag, undo stack, selection), `library`, `languages`, `ui` (theme, toasts, shortcuts).
- **Generated API client** from the OpenAPI schema (no hand-typed DTOs).
- **Design system:** Tailwind tokens, a small set of accessible components (Button, Input, Select, Tabs, Dialog, Menu, Toast, Tooltip, DataTable), light and dark themes, keyboard shortcuts (`⌘S` save, `⌘K` command palette, `/` search).

### 7.2 Screens

| Screen | Highlights |
|---|---|
| Login | One-click "Try as editor" / "Try as admin" buttons for the demo |
| Dashboard | Pages status, recent versions, inbox count, reset countdown banner |
| Pages | Table with status chips, filters, inline actions, create dialog with slug auto-fill, "Go live" panel |
| **Builder** | Left: block list (drag handle, collapse, duplicate, delete, add menu with search and categories). Centre: live preview in an iframe with device widths (desktop, tablet, mobile). Top: language tabs showing translation completeness, dirty indicator, save, history. Per-field components. Nested slots as indented trees. Undo/redo. Conflict dialog on `409` |
| Field components | Text and textarea with rich toolbar (B, I, U, link, line break, style menu), select, checkbox, link picker (internal pages + URL), image picker (library + upload + SVG), gallery and repeater (sortable), video picker (chunked upload with progress and poster capture), HTML (code editor), colour |
| Library | Master-detail: search, category chips, live preview with width toggle, long/short text, option controls |
| Designer | Element tree (drag to reorder, add by kind), inspector with tag select, class editor (chips, suggestions, "needs publish" badge), starters, live preview |
| History | Version list with summaries, side-by-side preview per language, restore |
| Media | Grid with filters, upload queue, usage info, delete protection |
| Redirects | Table, add dialog, loop and duplicate validation, test tool |
| Settings | Languages (enable, order, justify), layout (header and footer), text styles, history retention |
| System | Health, DB migration state, cache stats, rebuild, demo reset, version info |

### 7.3 Live preview mechanism
1. The builder store holds the draft.
2. A debounced watcher (250 ms) calls `POST /preview/render`.
3. The returned HTML is set as the iframe `srcdoc`; the iframe loads the public CSS and a tiny script that posts `block-click` messages to the parent (click a block in the preview to select it, as in the original).
4. For custom classes (designer), the preview iframe also loads the runtime Tailwind build (section 4.4).

### 7.4 Quality bar
TypeScript strict, ESLint + Prettier, component tests for each field type, Playwright flows, axe-core accessibility checks on the main screens, no `any` in new code.

---

## 8. Demo-specific design

| Concern | Decision |
|---|---|
| **Instant access** | `/login` shows "Try the demo" buttons (editor, admin). Demo accounts have fixed credentials listed in the README |
| **Shared sandbox with auto-reset** | A scheduled job restores the database from a seed snapshot every hour; the admin shows "Demo resets in 34 min". Simple, robust |
| **Per-visitor sandbox (stretch)** | `workspace_id` on all content tables (row-level security policy in Postgres, `SET app.workspace`); first login clones the seed. Strong portfolio story, but about a week of extra work |
| **Abuse limits** | 5 MB images, 30 MB videos, 10 uploads/hour, rate limits per IP, no script execution, trusted HTML disabled, outbound email disabled, user management hidden for `demo` |
| **Cost control** | Small VM or Fly machine that sleeps when idle; static assets cached; uploads capped to a volume of a few hundred MB, pruned by the reset job |
| **Public site** | `/` shows the fictional brand site in English and French; every page editable in the admin |
| **Guided tour** | Optional product tour (3-4 steps) on first login |
| **Data safety** | Seed content is fictional; no real personal data; contact form messages visible only in the demo inbox and wiped on reset |

---

## 9. Testing strategy

| Level | Tools | Focus |
|---|---|---|
| Unit | pytest, Hypothesis | `split`/`resolve`/`fallback` round-trips for every field type; slug rules; redirect loop detection; design cleaner; diff summaries |
| Security | pytest corpus | HTML sanitizer (all XSS vectors ported from the PHP tests), SVG sanitizer, URL parser look-alike domains, upload validation, path traversal, CSRF, authorization per role |
| Integration | pytest + Testcontainers (real Postgres) | Services in transactions; history and restore; page replace; cache invalidation via NOTIFY; slug uniqueness at DB level |
| API contract | **Schemathesis** against the OpenAPI document | Fuzz every endpoint for 5xx, schema conformance |
| Frontend unit | Vitest + Vue Test Utils | Field components, stores, preview debounce |
| End-to-end | Playwright | Login → create page → add blocks → translate → preview on mobile → save → history restore → public page assertion; accessibility with axe |
| Performance | Locust or k6 | Cache HIT vs MISS on the public site (publish the numbers in the README) |
| Regression | Visual snapshots of the public seed pages | Catches unintended CSS changes |

Targets: backend coverage ≥ 85 % on `app/blocks`, `app/html`, `app/services`; CI under 8 minutes.

---

## 10. DevOps and delivery

- **Local:** `make dev` runs Postgres (Docker), Flask with reload, Vite dev server with proxy; `make seed` loads demo data; `make test` runs everything.
- **Docker:** multi-stage builds (Node builds the SPA and Tailwind; Python image runs gunicorn); `docker-compose.yml` with `db`, `api`, `web` (Nginx), `worker`.
- **Config:** 12-factor env vars (`DATABASE_URL`, `SECRET_KEY`, `DEMO_MODE`, `UPLOAD_DIR`, `CACHE_BACKEND`), validated at startup.
- **Migrations:** Alembic; the container entrypoint runs `alembic upgrade head`.
- **CI (GitHub Actions):** lint (Ruff, mypy, ESLint), unit and integration tests with a Postgres service, frontend tests, build images, Schemathesis, Playwright on the built stack, upload coverage and screenshots as artifacts.
- **CD:** deploy on tag to Fly.io (or Render/Railway) with managed Postgres; health check `/api/v1/system/health`; a scheduled GitHub Action pings the demo.
- **Observability:** structured JSON logs (structlog), request ids, optional Sentry, a `/metrics` endpoint (stretch).
- **Backups:** nightly `pg_dump` kept 7 days (cheap, and a good habit to show).

---

## 11. Mapping: what replaces the PHP-specific parts

| PHP | Python version |
|---|---|
| `router.php`, `.htaccess` | Flask catch-all route + Nginx |
| JSON content files + `flock` + backups | PostgreSQL transactions + `page_versions` |
| `admin/upgrade.php`, `version.json` | Alembic migrations + `/system` page |
| `contact-mailer.php`, email settings | `inbox` table and admin screen |
| `create-admin.php`, password reset mail | `flask create-user` CLI; demo accounts |
| `lisez-moi.php` | In-app help drawer and README |
| `page-cache.php` (files) | `rendered_pages` table, `NOTIFY` invalidation |
| `npm run build:css` per deploy | Vite build + (stretch) CLI rebuild on designer save |
| Tailwind compiled classes in templates | Same: public CSS compiled; preview uses runtime Tailwind |
| `migrate-blocks.php`, seed defaults in code | `flask seed` and `flask import-php` |

---

## 12. Phases, tasks and acceptance criteria

Estimates are working days for one developer, full time. Add 30 % if working evenings and weekends.

### Phase 0: Foundations (3 days)
- Repo, tooling (uv/poetry, Ruff, mypy, pre-commit), Docker Compose with Postgres, Flask app factory, health endpoint, Vite + Vue + Tailwind skeleton, CI that runs lint and an empty test.
- **Done when:** `make dev` shows an empty admin shell talking to `/api/v1/system/health`; CI is green.

### Phase 1: Auth, users, DB core (4 days)
- Models and Alembic baseline for users, languages, pages, page_slugs, settings; argon2 login; CSRF; roles; demo-login endpoint; audit log writer; error handling with problem-JSON.
- **Done when:** login works in the SPA; role checks tested; migrations run from scratch.

### Phase 2: Pages, languages, public router (5 days)
- Pages CRUD, slug rules and reserved names, per-language slugs, status transitions, duplicate, archive, noindex default; language registry; catch-all public route; canonical rules; 404; sitemap; robots.
- **Done when:** a page created in the admin is reachable at its URL in each language; drafts return 404; slug conflicts are blocked by the database.

### Phase 3: Block engine and public rendering (7 days)
- Field types, registry, `split/resolve/fallback`; eight built-in block templates; page assembly with head tags; Tailwind public build; header and footer from settings; contact form to inbox.
- **Done when:** seed pages render pixel-sensible in English and French with fallback; unit and property tests green.

### Phase 4: Admin shell and pages manager (4 days)
- Layout, navigation, theme, toasts, data tables, pages list and dialogs, generated API client.
- **Done when:** all page management actions work from the UI with validation errors shown inline.

### Phase 5: Builder (9 days)
- Draft store, block list with drag and drop, add menu, per-field components (text, rich text, select, checkbox, link, image, repeater, gallery), language tabs with completeness, SEO panel, save with revision check, conflict dialog, preview endpoint and iframe, device widths, click-to-select, undo/redo, keyboard shortcuts.
- **Done when:** the Playwright "build a page in two languages" test passes and the preview matches the public render.

### Phase 6: Media and video (5 days)
- Image pipeline, SVG sanitizer, media library UI, chunked video upload with progress and retries, poster capture, video block, YouTube/Vimeo facade.
- **Done when:** a 40 MB video uploads in pieces under a 2 MB request limit; hostile uploads are rejected by tests.

### Phase 7: History, redirects, nested and reusable blocks (6 days)
- Version snapshots, diff summaries, history UI with preview and restore, replace-page action; redirect manager with auto-redirects on slug change/archive; slots (3 levels) in engine, API and builder; reusable blocks via the library page.
- **Done when:** restore and its undo work; renaming a slug keeps the old URL alive; nested blocks round-trip in all languages.

### Phase 8: Library, languages manager, layout editor, safe HTML (5 days)
- Block library screen; languages settings (including Korean); header and footer editor with wordmark; HTML block and text styles with the sanitizer corpus.
- **Done when:** library previews match the builder; every sanitizer vector passes.

### Phase 9: Cache and performance (2 days)
- `rendered_pages`, ETag/304, NOTIFY invalidation, rebuild-all, performance screen, benchmark and README numbers.
- **Done when:** a save purges only what changed and a HIT is measurably faster.

### Phase 10: Demo hardening and seed (3 days)
- Fictional brand content (EN/FR, about 8 pages), images, demo accounts, reset job and countdown, rate limits, upload quotas, hidden admin features, cleanup tasks.
- **Done when:** a stranger can use the live demo for 30 minutes without breaking it, and it resets itself.

### Phase 11: Test hardening and CI (4 days)
- Fill coverage gaps, Schemathesis, Playwright suite, axe checks, performance run, Docker image build in CI.
- **Done when:** CI is green end to end in under 8 minutes.

### Phase 12: Documentation and portfolio packaging (3 days)
- README with GIF and screenshots, architecture diagram, ADRs, API docs link, "Run it locally in 3 commands", live demo link, case study page.
- **Done when:** a recruiter understands the project in 60 seconds without cloning it.

**Subtotal MVP + Full:** about 60 working days (12 weeks) with a 20 % buffer; the cut-down MVP in section 15 is about 25 days.

### Release 3 (stretch, optional)
Designer (7 days), per-visitor workspaces (5), full-text search (2), server-side Tailwind rebuild (2), presence indicators via SSE (2), PHP importer (2).

---

## 13. Risks and mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Scope creep: the PHP app has 27 screens | Never finishes | Strict MVP; tiers in section 2; ship releases |
| Builder complexity (nested, drag and drop, i18n) | Schedule slip | Build the draft store and field components test-first; reuse one recursive block component for all levels |
| Sanitizer gaps | Security embarrassment on a public demo | Allowlist only, ported corpus, Schemathesis, no trusted mode in demo |
| Public demo abuse (spam uploads, hostile content) | Cost, reputation | Limits, hourly reset, no script execution, rate limits, small quotas |
| Client IP in the repo | Legal/relations | Fictional brand, new images, check contract, new repo with clean history |
| Hosting cost or cold starts | Poor first impression | Small always-on instance or fast wake-up; static caching; warm-up ping |
| Custom CSS classes not compiled | Designer feels broken | Runtime Tailwind in preview; later server rebuild |
| LISTEN/NOTIFY across hosts | Stale cache | Safety net by timestamps; fallback to short TTL |
| Time | Half-finished repo | Publish after each phase with a working demo; README states roadmap honestly |

---

## 14. Portfolio packaging checklist

- [ ] README: one-paragraph pitch, GIF (90 s), live demo link with credentials, feature list, architecture diagram, tech stack, "run locally" in three commands, test commands, roadmap.
- [ ] `docs/adr/`: 0001 Jinja for public site, 0002 JSONB + tree for blocks, 0003 cache invalidation with NOTIFY, 0004 sandbox reset strategy, 0005 CSS strategy for custom blocks.
- [ ] Badges: CI, coverage, license, live status.
- [ ] Screenshots: dashboard, builder (light and dark), library, history, mobile preview.
- [ ] OpenAPI docs publicly browsable at `/docs`.
- [ ] A short write-up: "Porting a PHP CMS to Flask, PostgreSQL and Vue: what I changed and why" (include benchmark numbers and the sanitizer test corpus).
- [ ] 2-minute screen recording with voice or captions.
- [ ] A clean first commit history (squash the early experiments), conventional commits, tags per release.
- [ ] Contact link and a line on your role: designed, built and deployed solo.

---

## 15. Recommended cut: a 5-week MVP

| Week | Deliverable |
|---|---|
| 1 | Phases 0 to 2: repo, auth, pages, languages, public router |
| 2 | Phase 3: block engine, 8 block templates, public rendering, seed content |
| 3 | Phase 4 and first half of 5: admin shell, pages manager, builder core (add, reorder, edit, save) |
| 4 | Second half of 5 and phase 7 part 1: live preview, language tabs, history and restore, image upload |
| 5 | Phase 10 to 12 (reduced): demo hardening, Docker, CI, README with GIF, deploy |

Everything else (nested and reusable blocks, video, library, designer, cache screen, redirect manager UI) arrives as releases 1.1, 1.2 and so on, each with its own short changelog, which also looks good on a commit history.

---

## 16. Decisions to confirm before starting

| # | Question | My recommendation |
|---|---|---|
| 1 | Public pages in Jinja or Vue? | Jinja (ADR-0001) |
| 2 | Marshmallow (APIFlask) or Pydantic v2? | APIFlask with Marshmallow for OpenAPI for free; Pydantic if you prefer the typing story |
| 3 | UI kit: Reka UI + own styling, or shadcn-vue? | shadcn-vue (fast to polish), with your own tokens |
| 4 | Sandbox: shared hourly reset, or per-visitor workspaces? | Shared reset for MVP; workspaces as a stretch |
| 5 | Cache backend: Postgres table or Redis? | Postgres table (one less service); Redis optional |
| 6 | Hosting? | Fly.io or Render with managed Postgres; a small VPS with Docker Compose is the cheapest |
| 7 | Brand and content for the seed? | Fictional "battery materials" startup (keeps the original's feel) or a design agency |
| 8 | Public repo name and license? | New name, MIT |
| 9 | Include the designer in the first public release? | No: it is the riskiest piece; ship it in release 3 |

---

## Appendix A: Field types

| Type | Stored where | Editor control | Notes |
|---|---|---|---|
| text | `block_texts` | input + rich toolbar | `plain=true` disables the toolbar (URLs) |
| textarea | `block_texts` | textarea + toolbar | blank line = new paragraph |
| html | `block_texts` | code box | cleaned by block policy |
| select | `blocks.shared` | select | value must be an option |
| checkbox | `blocks.shared` | toggle | |
| link | `blocks.shared` | page picker or URL | `page:<key>` for internal pages |
| color | `blocks.shared` | colour input | validated hex |
| image | src in `shared`, alt and caption in texts | picker + upload | |
| gallery | items in `shared`, alts in texts | sortable grid | |
| repeater | items in `shared`/texts | sortable rows | item fields are texts |
| video | file in `shared`, label in texts | picker + chunked upload | poster is a separate image field |
| blocks | child rows (`parent_id`, `slot`) | nested block list | 3 levels, 30 per slot |

## Appendix B: Built-in block types to port

hero, page intro, ribbon divider, text + big number, cards list, photo with caption, image strip, steps with photos, contact form with details, call to action, video, HTML, reusable block; preset blocks (text section, columns of cards, photo + text, photo grid); designed blocks (element tree).

## Appendix C: Core algorithms (pseudocode)

```
split(draft, lang):                          # editor payload -> storage
  for block in draft[:limit]:
    id = block.id if valid and unseen else new_id()
    for field in type(block).fields:
      match field.type:
        text/textarea/html: texts[field] = clean(value)       # keep blank only in English
        select/checkbox/link/color: shared[field] = validate(value)
        image/video: shared[field] = {src}; texts[field] = {alt|label, caption}
        gallery/repeater: items get stable ids; split item fields
        blocks: children = split(value, lang, depth+1)         # same id set
    yield structure_row(id, type, shared), texts_row(id, lang, texts)

resolve(block, texts, all_texts, depth):     # storage -> editor/render value
  merge shared + texts per field type; for slots resolve children recursively

apply_fallback(blocks, english, lang):       # blank translated text -> English text, recursively
history.save(page, note): snapshot -> hash -> skip if equal to latest -> insert -> prune
history.restore(page, v): save("before restore") -> replace blocks/texts/meta -> save("restored")
redirect.resolve(lang, path): page match (published) else redirect row (target must be live) else 404
```

## Appendix D: Seed content outline (fictional brand)

Home (hero, text + number, cards, call to action), Product, Technology (steps with photos), About (media + text), Pricing (columns of cards), Blog index (cards list, a few static posts), Contact (form), Legal; English and French; a hidden "V2" draft page to demonstrate go-live; two reusable blocks; one designed block (stretch); 20 free images.

## Appendix E: Environment variables

`DATABASE_URL`, `SECRET_KEY`, `APP_ENV` (dev/prod), `DEMO_MODE` (true/false), `DEMO_RESET_CRON`, `UPLOAD_DIR`, `MAX_IMAGE_MB`, `MAX_VIDEO_MB`, `CACHE_BACKEND` (db/memory), `RATE_LIMIT_STORAGE_URI`, `PUBLIC_BASE_URL`, `SENTRY_DSN` (optional), `ALLOWED_HOSTS`.

## Appendix F: Makefile targets

`make dev` · `make db-up` · `make migrate` · `make seed` · `make reset-demo` · `make test` · `make test-e2e` · `make lint` · `make typecheck` · `make openapi` (regenerates the TypeScript client) · `make build` · `make docker-up`.
