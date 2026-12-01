<?php
// Front controller: turns clean URLs into pages, and anything else into the 404 page.
//
// Which URLs exist is decided by the page registry (content/pages.json, edited in
// /admin/pages.php) and the redirect table (content/redirects.json, /admin/redirects.php):
//
//   /            -> home             /fr/            -> French home
//   /product     -> product page     /fr/a-propos    -> a page with its own French address
//   /sitemap.xml -> sitemap.php
//   a redirect   -> 301 / 302 to its destination
//   anything else -> 404 page (with a real 404 status code)
//
// Languages: fr, zh, ja have a prefix; English has none.
// Old addresses keep working: /product.php, /fr/contact.php ... are redirected (301)
// to the clean URL.
//
// Resolution order (after the checks on the raw path):
//   1. a published page whose address matches (in the visitor's language)
//   2. a redirect from that address
//   3. 404            (draft and archived pages answer 404 to visitors)
//
// How it is reached:
//   Apache   .htaccess sends every URL that is not a real file/folder here.
//   Local    php -S localhost:8000 router.php     (the built-in server ignores .htaccess)

require_once __DIR__ . '/includes/pages-core.php';
require_once __DIR__ . '/includes/redirects-core.php';
require_once __DIR__ . '/includes/page-cache.php';

function enw_router_redirect($to, $code = 301) {
    header('Location: ' . $to, true, $code);
    exit;
}

$r_langs  = array_values(array_diff(enw_page_langs(), ['en']));      // languages that have a URL prefix
$r_langRe = implode('|', array_map('preg_quote', $r_langs));

// --- 1. Normalise the requested path --------------------------------------
$r_uri   = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$r_path  = '/' . ltrim((string) preg_replace('#/+#', '/', rawurldecode($r_uri)), '/');
$r_query = (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '') ? '?' . $_SERVER['QUERY_STRING'] : '';

if (strpos($r_path, '..') !== false || strpos($r_path, "\0") !== false) {
    http_response_code(404);
    exit('404 Not Found');
}

// --- 2. PHP's built-in server only: let real files (css, images, /admin/...) through ----
if (PHP_SAPI === 'cli-server') {
    $r_isLegacy   = preg_match('#^/(?:(?:' . $r_langRe . ')/)?(?:index|product|contact)\.php$#', $r_path);
    $r_isLangRoot = preg_match('#^/(?:' . $r_langRe . ')/?$#', $r_path);
    if (!$r_isLegacy && !$r_isLangRoot && $r_path !== '/') {
        $r_file = __DIR__ . $r_path;
        if (is_file($r_file) && basename($r_path) !== 'router.php') {
            return false;
        }
        if (is_dir($r_file) && is_file(rtrim($r_file, '/') . '/index.php')) {
            return false;
        }
    }
}

// --- 3. Old .php addresses -> clean URLs (301) ------------------------------
if (preg_match('#^/(?:(' . $r_langRe . ')/)?(index|product|contact)\.php$#', $r_path, $m)) {
    $to = $m[2] === 'index' ? 'home' : $m[2];
    $lg = !empty($m[1]) ? $m[1] : 'en';
    $sl = enw_page_slug_for($to, $lg);
    enw_router_redirect('/' . enw_lang_prefix($lg) . ($sl === null ? '' : $sl) . $r_query);
}

// --- sitemap -----------------------------------------------------------------
if ($r_path === '/sitemap.xml') {
    require __DIR__ . '/sitemap.php';
    return;
}

// Anything that still looks like a file (missing image, script, ...) gets a plain 404, not a full page.
if (preg_match('#\.[A-Za-z0-9]{1,6}$#', $r_path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('404 Not Found');
}

// --- 4. Language prefix ----------------------------------------------------
$r_lang = null;
$r_rest = ltrim($r_path, '/');
if (preg_match('#^(' . $r_langRe . ')(?:/(.*))?$#', $r_rest, $m)) {
    $r_lang = $m[1];
    $r_rest = isset($m[2]) ? $m[2] : '';
    if ($r_path === '/' . $r_lang) {
        enw_router_redirect('/' . $r_lang . '/' . $r_query);          // /fr  ->  /fr/
    }
}
$r_base = '/' . ($r_lang !== null ? $r_lang . '/' : '');
$r_lgCode = $r_lang !== null ? $r_lang : 'en';

// --- 5. One canonical spelling: no trailing slash, lower case -------------------
if ($r_rest !== '' && substr($r_rest, -1) === '/') {
    enw_router_redirect($r_base . rtrim($r_rest, '/') . $r_query);    // /product/  ->  /product
}
$r_lower = strtolower($r_rest);
if ($r_rest !== $r_lower && (enw_page_find($r_lgCode, $r_lower, false) !== null || enw_redirect_find($r_lgCode, $r_lower) !== null)) {
    enw_router_redirect($r_base . $r_lower . $r_query);                // /Product  ->  /product
}

// --- 6. Dispatch -----------------------------------------------------------------
$r_key = enw_page_find($r_lgCode, $r_rest, false);      // published pages only
if ($r_key !== null) {
    if ($r_lang !== null) {
        $lang = $r_lang;   // the page templates read $lang to pick the language
    }
    define('ENWIRES_ROUTED', true);
    define('ENWIRES_PAGE_KEY', $r_key);
    define('ENWIRES_PAGE_FILE', enw_page_template_file($r_key));
    // HTML cache (includes/page-cache.php): serves a saved copy and exits, or captures this render to save it.
    $r_cache = enw_cache_begin($r_lgCode, $r_key, $r_lang === null, $r_query);
    require __DIR__ . '/' . ENWIRES_PAGE_FILE;
    enw_cache_end($r_cache);
    return;
}

// --- 7. Redirects -----------------------------------------------------------------
$r_red = enw_redirect_find($r_lgCode, $r_rest);
if ($r_red !== null) {
    $to = enw_redirect_target_url($r_red['to'], $r_lgCode);
    if ($r_red['to'][0] === '/' || strpos($r_red['to'], 'page:') === 0) {
        $to .= $r_query;
    }
    enw_router_redirect($to, $r_red['code']);
}

// --- 8. Not found ----------------------------------------------------------------
http_response_code(404);
if ($r_lang !== null) {
    $lang = $r_lang;
} elseif (isset($_COOKIE['enwires_lang']) && in_array($_COOKIE['enwires_lang'], enw_page_langs(), true)) {
    $lang = $_COOKIE['enwires_lang'];   // show the 404 in the language the visitor was using
}
define('ENWIRES_ROUTED', true);
define('ENWIRES_PAGE_KEY', 'notfound');
define('ENWIRES_PAGE_FILE', '404.php');
require __DIR__ . '/404.php';
