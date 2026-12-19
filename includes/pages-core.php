<?php
// Page registry. One entry per page of the site, stored in content/pages.json.
//
// Before this file existed the pages were hardcoded in several places. Now
// everything asks the registry:
//   enw_site_pages()  enw_block_pages()  enw_link_options()   (block-registry.php)
//   router.php        set-lang.php       header.php           sitemap.php
//
// Shape of an entry:
//   'template'  'blocks'  -> rendered by page.php (pages made in the admin)
//               'index.php' | 'product.php' | 'contact.php' | '404.php' -> legacy template
//   'status'    'published' | 'draft' | 'archived'
//   'slugs'     [lang => slug]. Missing language => the English slug. Home is ''.
//   'label'     name shown in the admin and as the default navigation text
//   'url'       false for pages that have no address of their own (the 404 page)
//   'noindex'   keep out of search engines + the sitemap
//   'system'    true for built-in pages: they cannot be deleted
//
// Pure functions, no dependency on the current language: usable by the router,
// the public site and the admin.

if (!defined('ENW_CONTENT_DIR')) {
    define('ENW_CONTENT_DIR', dirname(__DIR__) . '/content');
}
define('ENW_PAGES_FILE', ENW_CONTENT_DIR . '/pages.json');

require_once __DIR__ . '/languages-core.php';

/** The languages the site serves (enabled in admin/settings.php), 'en' first. */
function enw_page_langs() {
    return enw_enabled_langs();
}

/** URL prefix of a language: '' for English, 'fr/' ... */
function enw_lang_prefix($lang) {
    return ($lang === 'en' || !in_array($lang, enw_page_langs(), true)) ? '' : $lang . '/';
}

/** The built-in pages. They always exist, even if pages.json is missing or damaged. */
function enw_pages_defaults() {
    return [
        'home'     => ['template' => 'index.php',   'status' => 'published', 'slugs' => ['en' => ''],        'label' => 'Home',    'admin_label' => 'Home',                 'url' => true,  'noindex' => false, 'system' => true],
        'product'  => ['template' => 'product.php', 'status' => 'published', 'slugs' => ['en' => 'product'], 'label' => 'Product', 'admin_label' => 'Product (SiBoost)',     'url' => true,  'noindex' => false, 'system' => true],
        'contact'  => ['template' => 'contact.php', 'status' => 'published', 'slugs' => ['en' => 'contact'], 'label' => 'Contact', 'admin_label' => 'Contact',              'url' => true,  'noindex' => false, 'system' => true],
        'library'  => ['template' => 'blocks',      'status' => 'published', 'slugs' => [],                  'label' => 'Reusable blocks', 'admin_label' => 'Reusable blocks (shared)', 'url' => false, 'noindex' => true,  'system' => true],
        'notfound' => ['template' => '404.php',     'status' => 'published', 'slugs' => [],                  'label' => '404 page','admin_label' => '404 page (not found)', 'url' => false, 'noindex' => true,  'system' => true],
    ];
}

/** Slugs no page may use (real folders/files, language prefixes, special URLs). */
function enw_reserved_slugs() {
    $r = array_merge(['admin', 'assets', 'includes', 'content', 'data', 'set-lang', 'sitemap',
          'sitemap-xml', 'robots', 'router', 'index', 'page', 'api', 'node-modules', 'vendor'], enw_known_langs());
    foreach (glob(dirname(__DIR__) . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        $r[] = strtolower(basename($d));
    }
    return array_values(array_unique($r));
}

/** Content-file top-level keys a page key must never take. */
function enw_reserved_page_keys() {
    return ['nav', 'site', 'blocks', 'meta', 'layout', 'brand', 'footer', 'header', 'default', 'library', 'notfound'];
}

function enw_valid_page_key($key) {
    return is_string($key) && preg_match('/^[a-z][a-z0-9_]{1,30}$/', $key) === 1
        && !in_array($key, enw_reserved_page_keys(), true);
}

function enw_valid_slug($slug) {
    return is_string($slug) && strlen($slug) <= 60 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1;
}

function enw_pages_clean_entry($key, $e, $defaults) {
    $d = $defaults[$key] ?? null;
    if (!is_array($e)) {
        return $d;
    }
    $template = (is_string($e['template'] ?? null)) ? $e['template'] : 'blocks';
    if ($template !== 'blocks' && !in_array($template, ['index.php', 'product.php', 'contact.php', '404.php'], true)) {
        $template = 'blocks';
    }
    if ($d) {
        $template = $d['template'];   // built-in pages keep their template
    }
    $status = in_array($e['status'] ?? '', ['published', 'draft', 'archived'], true) ? $e['status'] : 'published';
    $slugs = [];
    if (isset($e['slugs']) && is_array($e['slugs'])) {
        foreach (enw_known_langs() as $l) {
            if (isset($e['slugs'][$l]) && is_string($e['slugs'][$l])) {
                $slugs[$l] = $e['slugs'][$l];
            }
        }
    }
    $url = $d ? $d['url'] : true;
    if ($url && !isset($slugs['en'])) {
        $slugs['en'] = $d ? $d['slugs']['en'] : $key;
    }
    $label = (isset($e['label']) && is_string($e['label']) && trim($e['label']) !== '') ? mb_substr(trim($e['label']), 0, 80) : ($d['label'] ?? $key);
    return [
        'template'    => $template,
        'status'      => ($d && $d['system']) ? (($status === 'archived') ? 'published' : $status) : $status,
        'slugs'       => $slugs,
        'label'       => $label,
        'admin_label' => $d['admin_label'] ?? $label,
        'url'         => $url,
        'noindex'     => !empty($e['noindex']),
        'system'      => $d ? true : false,
        'created'     => is_string($e['created'] ?? null) ? $e['created'] : '',
    ];
}

/** All pages (key => entry), built-ins first. */
function enw_pages_all($fresh = false) {
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $defaults = enw_pages_defaults();
    $raw = [];
    if (is_file(ENW_PAGES_FILE)) {
        $data = json_decode((string) file_get_contents(ENW_PAGES_FILE), true);
        if (is_array($data) && isset($data['pages']) && is_array($data['pages'])) {
            $raw = $data['pages'];
        }
    }
    $out = [];
    foreach ($defaults as $key => $d) {
        $out[$key] = enw_pages_clean_entry($key, $raw[$key] ?? $d, $defaults);
    }
    foreach ($raw as $key => $e) {
        if (isset($out[$key]) || !enw_valid_page_key($key)) continue;
        $c = enw_pages_clean_entry($key, $e, $defaults);
        if ($c) $out[$key] = $c;
    }
    $cache = $out;
    return $out;
}

function enw_page_get($key) {
    $all = enw_pages_all();
    return $all[$key] ?? null;
}

function enw_page_is_live($key) {
    $p = enw_page_get($key);
    return $p !== null && $p['status'] === 'published';
}

/** Script to include for a page. */
function enw_page_template_file($key) {
    $p = enw_page_get($key);
    if (!$p) return '404.php';
    return $p['template'] === 'blocks' ? 'page.php' : $p['template'];
}

/** Slug of a page in a language ('' for home), falling back to English. null = no URL. */
function enw_page_slug_for($key, $lang) {
    $p = enw_page_get($key);
    if (!$p || !$p['url']) return null;
    if (isset($p['slugs'][$lang])) return $p['slugs'][$lang];
    return $p['slugs']['en'] ?? '';
}

/** Key of the page that answers to this slug in this language, or null. Archived pages never match. */
function enw_page_find($lang, $slug, $includeDraft = true) {
    foreach (enw_pages_all() as $key => $p) {
        if (!$p['url'] || $p['status'] === 'archived') continue;
        if (!$includeDraft && $p['status'] !== 'published') continue;
        if (enw_page_slug_for($key, $lang) === $slug) return $key;
    }
    return null;
}

/** Key of the page whose slug (in ANY language) equals $slug; used for old links. */
function enw_page_find_any_lang($slug) {
    foreach (enw_pages_all() as $key => $p) {
        if (!$p['url']) continue;
        foreach (enw_page_langs() as $l) {
            if (enw_page_slug_for($key, $l) === $slug) return $key;
        }
    }
    return null;
}

/**
 * Why a slug cannot be used for a page in a language, or null when it is fine.
 * $ownKey = the page being edited (its own current slug is allowed).
 */
function enw_slug_problem($ownKey, $lang, $slug, $allowEmpty = false) {
    if ($slug === '') {
        return $allowEmpty ? null : 'The address cannot be empty.';
    }
    if (!enw_valid_slug($slug)) {
        return 'Use lower-case letters, digits and single dashes only (e.g. "about-us").';
    }
    if (in_array($slug, enw_reserved_slugs(), true)) {
        return '"' . $slug . '" is reserved by the system.';
    }
    foreach (enw_pages_all() as $key => $p) {
        if ($key === $ownKey || !$p['url'] || $p['status'] === 'archived') continue;
        if (enw_page_slug_for($key, $lang) === $slug) {
            return 'Another page (' . $p['label'] . ') already uses this address in this language.';
        }
    }
    return null;
}
