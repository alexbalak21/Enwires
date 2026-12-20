# Enwires CMS (rebuild)

Pages are edited in `/admin`, and **compiled to static HTML** in `public/_site/` every time you publish.
The web server serves those files directly. PHP is only used for the admin, the contact form, old-address
redirects, the 404 page, and as a fallback that renders a page live if its compiled file is missing.
Only `public/` is reachable from the web.

No Composer packages are required at runtime (PHP 8.3, SQLite, GD, DOM, mbstring, fileinfo).

## Quick start (local)

```bash
php bin/console migrate
php bin/console import /path/to/legacy-export      # folder containing content/ and data/ from the old site
php bin/console user:create you@example.com "Your Name" "a-long-password" admin
php bin/console build
ENW_INSECURE_COOKIE=1 php -S 127.0.0.1:8080 -t public infra/dev-router.php
# http://127.0.0.1:8080/        http://127.0.0.1:8080/admin/
```

## Commands

| Command | What it does |
|---|---|
| `php bin/console migrate` | Apply database migrations (also runs automatically on the first request) |
| `php bin/console import <dir>` | Import a legacy export; prints what it could not map |
| `php bin/console build` | Compile the published site into `public/_site/`, plus `sitemap.xml` and `robots.txt` |
| `php bin/console user:create <email> <name> <password> [admin\|editor]` | Create an admin account |
| `php bin/console backup [file]` | Consistent copy of the database (`VACUUM INTO`) |
| `php bin/console health` | Environment and site checks (also in the admin) |
| `php tests/run.php` | Unit and integration tests (53) |
| `bash tests/http.sh <legacy export>` | End-to-end tests over HTTP on a temporary copy (76) |
| `npm run build:css` | Rebuild `public/assets/css/tailwind.css` from `resources/site/site.css` |

## Layout

```
public/            web root: index.php (front controller), .htaccess, assets/, _site/ (generated)
src/               PHP classes (namespace Enwires\), PSR-4 autoloader in src/autoload.php
templates/         site/ (layout, header, footer), blocks/ (one file per block type), admin/
database/migrations/   SQL migrations
storage/           database, sessions, secret key, locks (never inside public/)
bin/console        CLI
infra/             nginx.conf, dev-router.php
tests/             run.php, http.sh
resources/site/    Tailwind source
```

## How it works

1. **Content** is one JSON document per page version: `{meta, blocks[]}`; each block holds shared `props`
   (layout, images, links) and per-language `i18n` texts. A blank translation shows the English text.
2. **Draft and publish.** Saving writes the draft only. *Save and publish* snapshots a version, checks that
   the whole site would build (links, images, addresses), then compiles it. If the check fails nothing is published.
3. **Compile.** `SiteBuilder` renders every live page in every enabled language into `public/_site.next/`,
   then swaps it in (two renames). While swapping, the PHP fallback renders live, so visitors never see an error.
4. **Serve.** `/product` is answered from `_site/product.html`, `/fr/` from `_site/fr/index.html` (see
   `public/.htaccess` or `infra/nginx.conf`). Everything else goes to `public/index.php`.

## Deploying

* Point the document root at `public/`. If the host cannot do that, put the app one level above the web
  folder and copy or link `public/` into it. Do not leave `src/`, `storage/` or `config/` under the web root.
* `storage/` and `public/` (for `_site/`, `sitemap.xml`, `robots.txt`, `assets/img/uploads/`) must be writable by PHP.
* Set `ENW_SITE_URL` to the canonical address, e.g. `https://enwires.com`, and redirect the other host and http to it.
* Contact emails use PHP `mail()`. Messages are always stored first (Admin > Messages), so a failed email loses nothing.
* The footer shows the year of the last build: run `php bin/console build` on 1 January (cron), or publish anything.
* Back up `storage/app.sqlite` (use `bin/console backup`) and `public/assets/img/`.

## Known gaps (planned, not built)

Languages manager screen (languages are seeded; edit the `languages` table), user management screens
(CLI only), video / HTML / reusable / nested blocks, block designer, drag-and-drop and live-as-you-type
preview (the preview refreshes on save), two-factor sign-in, image variants (WebP, srcset), SMTP mailer,
Turnstile, header/footer link labels beyond the three original pages, per-page JSON-LD.
