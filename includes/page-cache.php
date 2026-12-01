<?php
// HTML page cache: a published page is rendered once, saved as a .html file under data/cache/,
// and served from that file until something changes. Visitors then skip the templates, the JSON
// content files and the block rendering.
//
//   router.php            asks enw_cache_begin() before rendering and enw_cache_end() afterwards
//   admin saves           call enw_cache_purge() (see bs_write_locked() and cs_save())
//   admin/performance.php switch it on/off, purge, rebuild every page
//
// What is cached: GET requests for published pages, without a query string (so ?utm_source=... is
// always rendered fresh). What is never cached: POST (the contact form), the admin and its
// previews, 404s, redirects and drafts (they never reach this code).
//
// Freshness has three guards: (1) every admin save purges the cache; (2) a cached file older than any
// content/*.json, tailwind.css or main.js is ignored; (3) a render that was running while a purge
// happened is not stored. After uploading new PHP code by FTP, press "Purge" in admin/performance.php.
//
// The cache key is: host + current year (the footer shows the year) + language + page key.

define('ENW_CACHE_DIR', dirname(__DIR__) . '/data/cache');
define('ENW_CACHE_SETTINGS', dirname(__DIR__) . '/data/cache-settings.json');

function enw_cache_settings() {
    static $s = null;
    if ($s === null) {
        $d = is_file(ENW_CACHE_SETTINGS) ? json_decode((string) @file_get_contents(ENW_CACHE_SETTINGS), true) : null;
        $s = ['enabled' => (is_array($d) && array_key_exists('enabled', $d)) ? (bool) $d['enabled'] : true];
    }
    return $s;
}

function enw_cache_enabled() {
    return enw_cache_settings()['enabled'];
}

function enw_cache_set_enabled($on) {
    @mkdir(dirname(ENW_CACHE_SETTINGS), 0775, true);
    $ok = @file_put_contents(ENW_CACHE_SETTINGS, json_encode(['enabled' => (bool) $on]) . "\n", LOCK_EX) !== false;
    if ($ok) enw_cache_purge();
    return $ok;
}

/** Secret that lets the admin "Rebuild" button force a fresh render of a page. */
function enw_cache_token() {
    $f = dirname(__DIR__) . '/data/cache-token.txt';
    $t = is_file($f) ? trim((string) @file_get_contents($f)) : '';
    if (!preg_match('/^[a-f0-9]{32}$/', $t)) {
        $t = bin2hex(random_bytes(16));
        @file_put_contents($f, $t, LOCK_EX);
    }
    return $t;
}

function enw_cache_stamp_file() {
    return ENW_CACHE_DIR . '/.stamp';
}

function enw_cache_file($lang, $key) {
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $space = substr(md5($host), 0, 8) . '-' . date('Y');
    return ENW_CACHE_DIR . '/pages/' . $space . '/' . $lang . '/' . $key . '.html';
}

/** Newest modification time of everything a page is built from. */
function enw_cache_sources_mtime() {
    $root = dirname(__DIR__);
    $m = 0;
    foreach (glob($root . '/content/*.json') ?: [] as $f) $m = max($m, (int) @filemtime($f));
    foreach (['/assets/css/tailwind.css', '/assets/js/main.js'] as $f) $m = max($m, (int) @filemtime($root . $f));
    $m = max($m, (int) @filemtime(enw_cache_stamp_file()));
    return $m;
}

/** Delete every cached page. Called after every admin save. */
function enw_cache_purge() {
    $dir = ENW_CACHE_DIR . '/pages';
    if (is_dir($dir)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
    @mkdir(ENW_CACHE_DIR, 0775, true);
    @file_put_contents(enw_cache_stamp_file(), sprintf('%.6f', microtime(true)));   // when the last purge happened (microseconds)
}

function enw_cache_stamp_value() {
    return (float) @file_get_contents(enw_cache_stamp_file());
}

/** [files, bytes, newest file time]. */
function enw_cache_stats() {
    $n = 0; $bytes = 0; $newest = 0;
    $dir = ENW_CACHE_DIR . '/pages';
    if (is_dir($dir)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile()) { $n++; $bytes += $f->getSize(); $newest = max($newest, $f->getMTime()); }
        }
    }
    return ['files' => $n, 'bytes' => $bytes, 'newest' => $newest];
}

function enw_cache_send_lang_cookie($lang) {
    // The same cookie includes/header.php sets on a normal render: the language-detection on "/" reads it.
    if (!headers_sent()) setcookie('enwires_lang', $lang, time() + 60 * 60 * 24 * 365, '/');
}

/** Cache hit: send the file (with ETag / 304) and report true. */
function enw_cache_serve($lang, $key) {
    $f = enw_cache_file($lang, $key);
    if (!is_file($f)) return false;
    $mt = (int) filemtime($f);
    if ($mt < enw_cache_sources_mtime()) return false;       // something changed since it was built
    $size = (int) filesize($f);
    $etag = '"' . dechex($mt) . '-' . dechex($size) . '"';
    enw_cache_send_lang_cookie($lang);
    header('X-Enwires-Cache: HIT');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mt) . ' GMT');
    header('Cache-Control: public, max-age=0, must-revalidate');   // browsers revalidate: a 304 costs almost nothing
    header('Vary: Accept-Encoding');
    if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        return true;
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Length: ' . $size);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') readfile($f);
    return true;
}

/**
 * Called by router.php before it renders a published page.
 * Serves the cached copy and exits, or returns a context for enw_cache_end() when the output of this
 * render should be captured, or null when this request must not be cached.
 */
function enw_cache_begin($lang, $key, $isUnprefixedEnglish, $query) {
    if (!enw_cache_enabled()) return null;
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (($method !== 'GET' && $method !== 'HEAD') || $query !== '' || defined('ENWIRES_PREVIEW')) {
        header('X-Enwires-Cache: BYPASS');
        return null;
    }
    $force = isset($_SERVER['HTTP_X_ENWIRES_REBUILD']) && hash_equals(enw_cache_token(), (string) $_SERVER['HTTP_X_ENWIRES_REBUILD']);
    if (!$force) {
        // The English home page ("/") redirects visitors to their language first (cookie / browser language),
        // exactly as index.php does: that must happen before a cached page is sent.
        if ($key === 'home' && $isUnprefixedEnglish) {
            $GLOBALS['LANGUAGES'] = [];
            foreach (enw_page_langs() as $l) $GLOBALS['LANGUAGES'][$l] = ['prefix' => enw_lang_prefix($l)];
            require_once __DIR__ . '/language-detect.php';   // may redirect + exit
        }
        if (enw_cache_serve($lang, $key)) {
            exit;
        }
    }
    header('X-Enwires-Cache: MISS');
    ob_start();
    return ['lang' => $lang, 'key' => $key, 'start' => microtime(true)];
}

/** Called after the page was rendered: send it and, when it is a plain successful page, keep a copy. */
function enw_cache_end($ctx) {
    if ($ctx === null) return;
    $html = ob_get_clean();
    echo $html;
    if (http_response_code() !== 200 || strpos($html, '</html>') === false) return;
    foreach (headers_list() as $h) {
        if (stripos($h, 'Location:') === 0) return;
    }
    if (enw_cache_stamp_value() > $ctx['start']) return;   // a purge happened while rendering: this copy may be stale
    $f = enw_cache_file($ctx['lang'], $ctx['key']);
    $dir = dirname($f);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return;
    $tmp = $f . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $html) !== false) {
        @rename($tmp, $f);
    }
}
