# Enwires: Page Builder, Block Builder, Block Library and Custom Router

Implementation plan. Written against the current code base (PHP, JSON content files, Tailwind v4 on the public site).

---

## 1. Goal

The client wants to add pages themselves. That requires four things:

| Piece | What it lets the client do |
|---|---|
| **Page builder** | Create, rename, publish, hide and delete pages; set title, description and URL per language |
| **Custom router** | Make URLs point to new and old pages; manage redirects; no code change for a new page |
| **Block library** | See every block type available, preview it, add it to a page |
| **Block builder** | Create and edit custom block types without a developer |

### Non-goals (for this plan)

- Converting the admin interface to Tailwind.
- Moving content from JSON files to a database (the code already isolates reads and writes in a few functions, so this stays possible later).
- A free-form visual designer (drag anything anywhere). See section 4.

---

## 2. Current state (what the code does today)

### 2.1 Pages and routes are hardcoded in several places

| Where | What is hardcoded |
|---|---|
| `includes/block-registry.php` `enw_site_pages()` | The list of pages: key, template file, slug, label |
| `includes/block-registry.php` `enw_block_pages()` | The pages the builder can edit |
| `includes/block-registry.php` `enw_link_options()` | The pages a button can link to, stored as file names (`product.php`) |
| `router.php` `$r_pages` | URL path to page key and script |
| `router.php` regexes and `.htaccess` | Legacy `.php` redirects for `index`, `product`, `contact`; language prefixes `fr|zh|ja` |
| `index.php`, `product.php`, `contact.php`, `404.php` | One template file per page |
| `content/{lang}.json` | Page meta stored under `home.meta.title`, `home.meta.description`, `home.meta.keywords`, and so on |

### 2.2 Block data model (good, keep it)

- `content/structure.json`: per page, an ordered list of blocks. Each block has `id`, `type` and `shared` fields (language independent: layout choices, image file names, link targets).
- `content/{lang}.json`: the translated texts of each block, keyed by page and block id.
- English is the fallback for any missing translation (`enw_apply_fallback()` in `includes/blocks-core.php`).
- Block types live in `includes/block-registry.php` (`enw_block_types()`: label and fields) plus one template per type in `includes/blocks/<type>.php`.
- Field types already supported: `text`, `textarea`, `select`, `link`, `checkbox`, `image`, `gallery`, `repeater`.

### 2.3 The admin builder is already page-driven

`admin/builder.php?page=KEY` and `admin/builder-save.php` work from a page key. Once the list of pages is dynamic, the existing builder can edit new pages with little change. Saving goes through `admin/includes/blocks-store.php` (`bs_*`), which already does backups and conflict checks.

### 2.3 Other facts that matter

- The contact form's validation and sending live in `contact.php`. The `contact-form` block only draws the form.
- The language switcher links to `/set-lang.php?lang=XX&to=<slug>`, so it currently depends on slugs being identical across languages.
- Since the Tailwind migration, block templates use utility classes. **A new Tailwind class only exists after the CSS is rebuilt.** This shapes the block builder design (section 4).
- `.htaccess` already sends every URL that is not a real file or folder to `router.php`, so new pages need no Apache change.

---

## 3. Decisions to confirm before coding

| # | Question | Recommendation | Impact if different |
|---|---|---|---|
| D1 | Slugs per language (`/fr/a-propos`) or one slug for all? | Per language, defaulting to the same slug | Simpler router and switcher if one slug only (about 1 day less) |
| D2 | Nested URLs (`/products/sibost`)? | Flat first; design the data so `parent` can be added | Nested adds slug path validation and nav tree UI (about 2 days) |
| D3 | Who can create block types: the client or only you? | Client can build from presets; you add special ones in code | If only you, drop phase 6 (about 4 days) |
| D4 | Reusable blocks (edit once, update everywhere)? | Yes, but last | If not needed, "copy block to another page" is enough (saves 1.5 days) |
| D5 | Admin roles: can every admin user create pages? | Yes for now | A role system is separate work |
| D6 | Delete page: hard delete or archive? | Archive (keep content, hide and 301) | Hard delete needs stricter confirmation |

---

## 4. The key design choice: how a block builder works with compiled Tailwind

Tailwind only generates CSS for class names it finds in source files at build time. A block invented in the admin cannot bring new classes with it.

### Options

| Option | How | Pros | Cons |
|---|---|---|---|
| **A. Configurable blocks (recommended)** | A custom block type is JSON: fields plus layout options. Each option maps to a fixed, fully written class set already compiled | No rebuild; safe; consistent design; fast | The client cannot invent a layout that is not offered |
| B. Developer-only block types | As today: registry entry plus PHP template plus CSS rebuild | Total freedom | Needs a developer for every block |
| C. Runtime CSS | Tailwind browser build or server-side compile | Any class works | Heavy, slower, harder to secure; not advised |

### Plan

Build **A**, keep **B** for anything special. Both kinds appear in the same library.

### How A works

A custom block type is a layout preset with fields. Example presets (each one is a PHP template with every class written out in full):

| Preset | Fields offered | Options (each maps to a literal class set) |
|---|---|---|
| `section` | heading, text, button | background (bg, charcoal, paper), alignment (left, center), width (narrow, normal) |
| `columns` | heading, repeater of {title, text, image} | columns (2, 3, 4), card style (plain, bordered), image position |
| `media-text` | heading, text, image, button | image side (left, right), background |
| `gallery` | heading, gallery | columns (2, 3, 4), spacing |
| `rich-text` | heading, long text | width, background |
| `feature-list` | heading, repeater of {title, text} | layout (list, grid), numbered |

The block builder lets the client:

1. Pick a preset.
2. Name the new block type and give it an icon and description.
3. Choose which fields are shown to editors, and set defaults for the layout options.
4. Save it, so it appears in the library and the "add block" picker.

**Rule for the PHP:** every class must appear as a complete literal string, for example in a map such as `['2' => 'grid-cols-2', '3' => 'grid-cols-3']`, never built with string concatenation. Then Tailwind sees them and they are compiled once, when you add the preset.

---

## 5. Target architecture

### 5.1 Page registry: `content/pages.json`

One entry per page. The three existing pages and the 404 page are seeded from the current hardcoded lists.

```json
{
  "version": 1,
  "pages": {
    "home": {
      "template": "index.php",
      "status": "published",
      "slugs": { "en": "", "fr": "", "zh": "", "ja": "" },
      "label": "Home",
      "show_in_nav": true,
      "noindex": false,
      "system": true,
      "updated": "2026-11-15T20:00:00Z"
    },
    "about": {
      "template": "blocks",
      "status": "draft",
      "slugs": { "en": "about", "fr": "a-propos" },
      "label": "About us",
      "show_in_nav": false,
      "noindex": false,
      "system": false,
      "parent": null
    }
  }
}
```

Notes:

- `template`: `blocks` means the generic `page.php`. A file name (for example `contact.php`) keeps a legacy template working. `system: true` pages cannot be deleted (home, 404).
- A language without an entry in `slugs` falls back to the English slug.
- Page keys are immutable ids (letters, digits, dash). Slugs can change; keys cannot. Everything else (structure.json, nav, links) refers to the key.
- Page meta (title, description, keywords, social image) moves to the page's language data: `content/{lang}.json` under `pages.<key>.meta`. The old `home.meta.*` keys stay as a fallback during migration.

### 5.2 Redirects: `content/redirects.json`

```json
{
  "version": 1,
  "redirects": [
    { "id": "r1", "from": "/old-offer", "to": "/product", "code": 301, "lang": "*", "auto": false },
    { "id": "r2", "from": "/fr/a-propos-old", "to": "/fr/a-propos", "code": 301, "lang": "fr", "auto": true }
  ]
}
```

- `auto: true` entries are created by the system when a slug changes or a page is archived.
- Validation: no loops, no redirect from a URL that is a live page, `to` must be a live page or an external https URL.

### 5.3 Block definitions: `content/block-types/<type>.json`

```json
{
  "type": "values-grid",
  "label": "Values grid",
  "description": "Three or four values with a title and text",
  "preset": "columns",
  "fields": ["heading", "items"],
  "item_fields": ["title", "text"],
  "options": { "columns": "3", "card_style": "bordered", "bg": "charcoal" },
  "sample": { "heading": "Our values", "items": [{ "title": "Quality", "text": "..." }] },
  "created": "2026-11-15T20:00:00Z"
}
```

Built-in types still come from the PHP registry. A loader merges both lists into one `enw_block_types()` result with a `source` flag (`code` or `custom`). Custom types render through the preset's generic template, with the options mapped to classes.

### 5.4 Reusable blocks

A block with `type: "ref"` and `target: "<saved block id>"`. The saved block is stored in `content/library.json` (structure) and in the language files (texts). The renderer resolves the reference at render time. The admin shows "used on N pages" and warns before deletion.

### 5.5 Router

`router.php` stops using a hardcoded `$r_pages` array. It calls a function in a new `includes/routes.php`:

```
enw_routes_resolve(lang, path) -> one of:
  { type: 'page',     key, script }
  { type: 'redirect', to, code }
  { type: 'notfound' }
```

Resolution order:

1. Legacy `.php` redirects for the three original pages (kept as today).
2. Real files (local server only), as today.
3. Language prefix detection, driven by the languages list (no more hardcoded `fr|zh|ja` in two places).
4. Redirect table.
5. Published page whose slug for this language matches.
6. English slug fallback for languages without their own slug (optional, decided with D1).
7. 404.

A route table is built from the registries and cached in a small file under `data/` (rebuilt whenever pages or redirects are saved).

Reserved slugs that no page may use: `admin`, `assets`, `includes`, `content`, `data`, `fr`, `zh`, `ja`, `set-lang`, plus any real top-level file or folder name.

### 5.6 Generic template: `page.php`

```
page.php  (key from ENWIRES_PAGE_KEY)
  -> sets $pageTitle / $pageDescription / $pageKeywords from the page meta
  -> includes header.php
  -> enw_render_blocks($key)
  -> includes footer.php
  -> returns 404 for draft pages unless the admin preview is active
```

### 5.7 Contact form handling

Move validation and sending out of `contact.php` into `includes/contact-handler.php`. It runs for any page that contains a `contact-form` block and receives a POST. The block draws the form and reads the result from `$GLOBALS['enw_contact']`, as it does now. The form's action points at the current page URL.

---

## 6. Admin screens

| Screen | File | Purpose |
|---|---|---|
| Pages list | `admin/pages.php` | Table of pages: label, URL per language, status, in nav, last edited. Actions: edit blocks, settings, duplicate, archive |
| Page settings | `admin/page-edit.php` | Label, key (read-only after creation), slugs per language, status, nav flag, noindex, meta fields per language |
| Create page | `admin/page-new.php` (or a modal in pages.php) | Label, slug, start from: empty, duplicate of another page, or a template |
| Block builder (existing) | `admin/builder.php?page=KEY` | Unchanged flow; its "add block" picker reads from the block library |
| Block library | `admin/blocks.php` | List of all block types with preview; filter by source; "create custom block" and "duplicate and edit" |
| Block type editor | `admin/block-type-edit.php` | Choose preset, fields, option defaults, sample data, live preview |
| Redirects | `admin/redirects.php` | Table with add, edit, delete, test URL; shows automatic entries |
| Navigation | `admin/layout.php` (existing) | Page picker reads from the registry; shows the "page is a draft" warning |

Common rules: CSRF tokens as the existing admin pages do; every save goes through a `*-store.php` with a dated backup and the version check used today.

---

## 7. File-by-file change list

### New files

| File | Purpose |
|---|---|
| `includes/pages-core.php` | Load, validate and clean `pages.json`; page lookups by key and by slug |
| `includes/routes.php` | Build and cache the route table; `enw_routes_resolve()` |
| `includes/redirects-core.php` | Load, validate and match redirects |
| `includes/block-types-core.php` | Load custom block definitions; merge with the code registry |
| `includes/blocks/preset-*.php` | One generic template per preset (`section`, `columns`, `media-text`, `gallery`, `rich-text`, `feature-list`) |
| `includes/contact-handler.php` | Contact form logic moved out of `contact.php` |
| `page.php` | Generic page template |
| `admin/pages.php`, `page-edit.php`, `page-save.php` | Page builder |
| `admin/blocks.php`, `block-type-edit.php`, `block-type-save.php` | Library and block builder |
| `admin/redirects.php`, `redirects-save.php` | Redirect manager |
| `admin/includes/pages-store.php` | Save pages with backups and conflict checks (same pattern as `blocks-store.php`) |
| `admin/migrate-pages.php` | One-time seed of `pages.json` (like `migrate-blocks.php`) |
| `sitemap.php` (routed as `/sitemap.xml`) | Generated from the registry |

### Modified files

| File | Change |
|---|---|
| `router.php` | Replace `$r_pages` and hardcoded language and legacy regexes with calls to `routes.php` |
| `includes/block-registry.php` | `enw_site_pages()`, `enw_block_pages()` and `enw_link_options()` read the registry; `enw_block_types()` merges custom types |
| `includes/blocks-core.php` | Page defaults and structure lookups work for any registered page key; support `ref` blocks |
| `includes/layout-core.php` | `enw_nav_page_options()` reads the registry; nav items store page keys |
| `includes/header.php` | Alternate (hreflang) URLs use the per-language slugs; draft pages get `noindex` |
| `/set-lang.php` | Accept a page key (`to=about`) and redirect to that page's slug in the target language |
| `includes/blocks.php` | `enw_link_href()` resolves a page key as well as legacy file names |
| `index.php`, `product.php`, `contact.php`, `404.php` | Kept as legacy templates; later reduced to thin wrappers around `page.php` |
| `admin/builder.php`, `builder.js` | "Add block" picker shows library entries (category, preview); `ref` block UI |
| `admin/includes/layout-header.php` | New menu entries: Pages, Block library, Redirects |
| `.htaccess` | Only if needed: the legacy `.php` redirect rules stay as they are |
| `README.md` | New sections for pages, blocks and redirects (English and French) |

---

## 8. Phases, tasks and acceptance criteria

### Phase 0: Decisions and safety net (0.5 day)

- Answer D1 to D6 (section 3).
- Re-use the screenshot comparison from the Tailwind work: old vs new for Home, Product, Contact, 404, FR, ZH, JA at 1280 px and 375 px.
- Add a script that requests every public URL and records status and a content hash, so route changes can be compared.

**Done when:** decisions written down, baseline screenshots and URL list saved.

### Phase 1: Page registry and seed (1.5 days)

Tasks:

1. Write `pages-core.php` with load, save, clean and lookup functions.
2. Write `migrate-pages.php` to create `pages.json` from the current lists, including slugs and labels.
3. Point `enw_site_pages()`, `enw_block_pages()` and `enw_link_options()` to the registry.
4. Move page meta lookups to a helper that reads the new location first and the old `*.meta.*` keys second.
5. Map legacy link values (`product.php`) to page keys when reading saved content.

**Done when:** the site renders identically (screenshot diff is clean, URL hashes unchanged) and the admin builder still lists the same pages.

### Phase 2: Dynamic router and generic template (2 days)

Tasks:

1. Write `routes.php`: build the table from the registry, cache it, invalidate on save.
2. Rewrite `router.php` to use it; keep the legacy `.php` redirects and the trailing slash and lowercase rules.
3. Write `page.php`; draft pages return 404 to visitors.
4. Update `set-lang.php` and the header's language switcher and hreflang to use page keys and per-language slugs.
5. Add the reserved slug list.
6. Test with a hand-edited `pages.json` containing a new page.

**Done when:** a page added by editing `pages.json` is reachable at its URL in each language, drafts return 404, the language switcher lands on the right page, and the existing URLs behave exactly as before.

### Phase 3: Page builder UI (3 days)

Tasks:

1. `pages-store.php` with backups, version check and slug uniqueness validation (per language, against pages and redirects, and against reserved names).
2. Pages list, create, edit settings, publish and unpublish, archive.
3. Create-from options: empty, duplicate an existing page (copy structure and texts for every language), or a starter template.
4. Meta fields per language with a live character counter and fallback to English.
5. "Used by" check before archive: navigation items, button links, redirects.
6. Menu entries in the admin header.

**Done when:** the client can create a page, add blocks with the existing builder, publish it, and see it live; changing a slug keeps the old address working through an automatic redirect (phase 4).

### Phase 4: Redirect manager (1 day)

Tasks:

1. `redirects-core.php`: match, validate, cache with the route table.
2. Admin list and editor, with a "test this URL" field.
3. Automatic 301 on slug change or archive (flagged `auto`, editable).
4. Loop detection and chain flattening (A to B to C becomes A to C).

**Done when:** redirects work in every language, loops are refused, and archived pages redirect to the chosen target.

### Phase 5: Block library (2 days)

Tasks:

1. `block-types-core.php`: merge code and custom types; add a `category` and `description` to existing registry entries.
2. `blocks.php`: grid of block types with a rendered preview from sample data.
3. Replace the builder's "add block" menu with the library picker (search, categories).
4. Per-type actions: duplicate (becomes a custom type), hide from the picker.

**Done when:** every existing block type appears with a correct preview and can be added from the picker.

### Phase 6: Block builder (4 days, skip if D3 is "developer only")

Tasks:

1. Write the preset templates with literal class maps; rebuild the Tailwind CSS once.
2. Block type JSON format and validation (preset exists, fields allowed, options within the allowed values).
3. `block-type-edit.php` with live preview using the existing preview iframe approach.
4. Rendering path: custom type to preset template with options mapped to classes.
5. Translation handling: custom block texts use the same shared/translated split as built-in blocks.
6. Deleting or changing a type: show which pages use it; refuse deletion while in use, or convert the blocks.

**Done when:** a client can create a "Values grid" type from the `columns` preset, add it to a page, translate it, and see the result with correct styling and no CSS rebuild.

### Phase 7: Reusable blocks (1.5 days, optional, D4)

Tasks:

1. "Save as reusable" action in the builder; library storage.
2. `ref` block rendering and editing (edit the original, not the copy).
3. "Used on N pages" list; "detach" (convert to a normal block) action.

**Done when:** editing a reusable block updates every page that uses it, and detaching leaves a normal editable block.

### Phase 8: QA, SEO and documentation (1.5 days)

Tasks:

1. Full screenshot and URL regression against the phase 0 baseline.
2. `sitemap.xml` from the registry (published, indexable pages, all language URLs).
3. `noindex` for drafts and flagged pages; correct canonical and hreflang with per-language slugs.
4. Backups and restore tested for pages, redirects and block types.
5. README updates (English and French) and an admin help page.

**Done when:** no visual regressions, all checks pass, documentation updated.

### Effort summary

| Phase | Days |
|---|---|
| 0 Decisions and safety net | 0.5 |
| 1 Page registry and seed | 1.5 |
| 2 Dynamic router and generic template | 2 |
| 3 Page builder UI | 3 |
| 4 Redirect manager | 1 |
| 5 Block library | 2 |
| 6 Block builder | 4 |
| 7 Reusable blocks | 1.5 |
| 8 QA, SEO, docs | 1.5 |
| **Total** | **17** |

**Minimum useful release:** phases 0 to 4 (about 7.5 days) give the client new pages and route management. Phases 5 to 7 add the block side.

---

## 9. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Dangling links when a page is renamed or deleted (nav items, button links) | "Used by" check; links store page keys, not URLs; automatic redirect on slug change |
| Slug collisions with real folders, language prefixes or other pages | One shared reserved list used by router and admin; uniqueness check on save |
| Language switcher breaks with per-language slugs | Switch to page keys in `set-lang.php` in phase 2, before any page is added |
| Concurrent edits corrupting JSON registries | Atomic writes, version checks and dated backups, same pattern as `blocks-store.php` |
| Draft pages leaking | Router returns 404 for drafts; admin preview defines the existing preview constant |
| New Tailwind classes missing in production | Preset templates use literal class maps; rebuild once when adding presets; keep the build step in the README |
| Route table cache out of date | Rebuild on every save of pages or redirects; fall back to rebuilding if the cache file is missing or unreadable |
| Contact form behaving differently when moved | Move logic unchanged into `contact-handler.php`; test submit, validation errors and the email on the existing contact page first |
| Regressions on the original pages | Phase 0 baseline; each phase ends with the same screenshot and URL comparison |
| Existing content referencing `product.php` style links | Compatibility map when reading, rewrite to keys on next save |

---

## 10. Test plan

### Automated checks (scripted, run after every phase)

- Request every published URL in every language: status code and content hash compared to the baseline.
- Request legacy URLs (`/product.php`, `/fr/contact.php`): expect 301 to the clean URL.
- Request a draft page URL: expect 404; with the preview constant: expect 200.
- Request reserved or unknown paths: expect 404.
- Screenshot comparison at 1280 px and 375 px for all pages and languages.
- `php -l` on every PHP file.

### Manual checks

- Create a page, add blocks, translate to French, publish, open from the language switcher.
- Change the slug and confirm the old URL redirects.
- Archive a page used in navigation: confirm the warning and the redirect.
- Create a custom block type, use it on two pages, edit the type and confirm both pages update.
- Submit the contact form from a new page.
- Restore a backup of `pages.json`.

---

## 11. Rollout

1. Take a full backup of `content/` and `data/` before deploying phase 1.
2. Deploy phases 1 and 2 first; run `admin/migrate-pages.php` once; verify the baseline.
3. Deploy the admin screens (phases 3 and 4) and create one real test page with the client.
4. Deploy the block library and builder (phases 5 to 7) when ready.
5. Rebuild the Tailwind CSS (`npm run build:css`) whenever a preset template is added, and upload `assets/css/tailwind.css`.

---

## 12. Open questions

1. Per-language slugs or one shared slug (D1)?
2. Flat URLs only, or nested (D2)?
3. Can the client create block types, or only choose from a library (D3)?
4. Are reusable blocks needed (D4)?
5. Should drafts be previewable through a private link for the client's colleague, or only inside the admin?
6. Is a `sitemap.xml` wanted at launch?
