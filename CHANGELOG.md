# Changelog

## 3.0.0

New
- **Safe HTML in every text field**: links, underline, superscript / subscript and approved text styles
  (`<span class="…">`), with a formatting toolbar and a "Style" menu in the page builder. Everything else is removed.
- **HTML block** (and an *HTML* element in the block designer): paragraphs, headings, lists, tables, images, simple
  videos, classes and a few style properties. Scripts, iframes and forms are removed unless an admin switches the
  HTML block to "trusted" in Settings.
- **Page history** (`admin/history.php`): a version at every save with date, author and a summary of the changes,
  preview in any language, and *Restore* (the replaced state is kept, so a restore can be undone).
- **Go live**: *Replace a page with another* copies a V2 page's content into a built-in page (Home / Product / Contact)
  while keeping its address; history keeps the old content. New pages start hidden from search engines.
- **Languages manager** (`admin/settings.php`): enable, disable and reorder languages, per-language justified text.
  **Korean** is available (off by default until translated). The old `fr/`, `zh/`, `ja/` folders are gone: the router
  and `.htaccess` follow the language list.
- **Wordmark image** in Header & footer replaces the brand name and tagline next to the logo. SVG uploads are accepted
  and cleaned (scripts, event handlers and external references are removed).
- **Video**: poster image captured automatically at upload, and YouTube / Vimeo (privacy mode, click to load) as an
  alternative to a hosted file.
- **Upgrade screen** (`admin/upgrade.php`): checks the server, creates folders, records the version, takes the first
  history snapshot of every page.
- Backup retention raised from 30 to 200 copies per file.

## Upgrading
1. Back up `content/`, `data/` and `assets/`.
2. Upload the new files.
3. Open `/admin/upgrade.php` and press *Run the upgrade*.
4. If you changed classes: `npm run build:css`, upload `assets/css/tailwind.css`.
5. *Performance > Empty the cache* (the upgrade does it for you).
