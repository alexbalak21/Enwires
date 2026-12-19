<?php
// Site-wide configuration for Enwires website

define('SITE_NAME', 'ENWIRES');
define('SITE_EMAIL', 'contact@enwires.com');           // default only — the live value is edited in /admin/layout.php
define('SITE_LOCATION', 'Grenoble, France'); // default only — the live value is edited in /admin/layout.php
define('SITE_YEAR', date('Y'));

// Used to build canonical URLs and Open Graph tags. Update this once the
// site has a real domain.
define('SITE_URL', 'https://www.enwires.com/');

// Default SEO fallbacks, used on any page that doesn't set its own
// $pageDescription / $pageKeywords before including header.php.
define('DEFAULT_DESCRIPTION', 'Enwires develops SiBoost, a silicon-graphite composite that increases the energy density of lithium-ion batteries.');
define('DEFAULT_KEYWORDS', 'Enwires, SiBoost, silicon graphite composite, battery anode material, lithium-ion battery, energy density, graphite silicon anode, battery materials Grenoble');

// Root-absolute path for CSS/JS/images. These are the same physical files
// for every language, so this never changes based on which language folder
// served the page (e.g. /fr/product.php still loads /assets/css/style.css).
define('ASSETS_URL', '/');

// --- Language / i18n setup -------------------------------------------------
//
// $lang is set by the page BEFORE requiring this file:
//   - root pages (index.php, product.php, contact.php) default to 'en'
//   - /fr/, /zh/, /ja/ wrapper pages set $lang explicitly before requiring
//     the matching root page
require_once __DIR__ . '/languages-core.php';
if (!isset($lang) || !in_array($lang, enw_enabled_langs(), true)) {
    $lang = 'en';
}
define('CURRENT_LANG', $lang);

// prefix    = URL folder for this language ('' for the default/English root)
// html_lang = BCP47 tag for <html lang="..."> and hreflang links
// og_locale = Open Graph locale format (used by Facebook/LinkedIn previews)
$GLOBALS['LANGUAGES'] = [];
foreach (enw_enabled_langs() as $code) {
    $GLOBALS['LANGUAGES'][$code] = enw_known_languages()[$code];
}

// Root-absolute path prefix for internal page links in the current
// language, e.g. '/' for English, '/fr/' for French.
define('PAGE_BASE', '/' . $GLOBALS['LANGUAGES'][CURRENT_LANG]['prefix']);

require_once __DIR__ . '/i18n.php'; // defines t()
require_once __DIR__ . '/blocks.php'; // defines enw_render_blocks() etc. (needs PAGE_BASE / ASSETS_URL above)
require_once __DIR__ . '/layout.php'; // header / footer settings (edited in /admin/layout.php)
