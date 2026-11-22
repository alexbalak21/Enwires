<?php
// Target of every language-switcher link (see includes/header.php).
//
// Why this exists rather than linking straight to the target language URL:
// a plain link to e.g. "/fr/" would still arrive at the server carrying
// the OLD "enwires_lang" cookie (cookies only update once a response comes
// back), and language-detect.php would read that stale cookie on "/" and
// redirect back to the wrong language. Routing through here sets the new
// cookie and redirects in the same response, so the follow-up request
// always carries the correct, just-chosen language.

require_once __DIR__ . '/includes/config.php';

$supported = array_keys($GLOBALS['LANGUAGES']);

$target = isset($_GET['lang']) ? $_GET['lang'] : 'en';
if (!in_array($target, $supported, true)) {
    $target = 'en';
}

// Only allow returning to a known page: "to" is a page key from the page registry
// ('home', 'product', 'about' ...). The old links (a slug such as '', 'product' or
// 'product.php') still work. Never pass it straight into the redirect unchecked,
// to avoid turning this into an open redirect.
require_once __DIR__ . '/includes/pages-core.php';
$to = isset($_GET['to']) ? strtolower(basename((string) $_GET['to'])) : '';
$returnKey = null;
if ($to !== '' && enw_page_get($to) !== null && enw_page_is_live($to)) {
    $returnKey = $to;
} else {
    $legacy = ($to === 'index.php') ? '' : (substr($to, -4) === '.php' ? substr($to, 0, -4) : $to);
    $found = enw_page_find_any_lang($legacy);
    if ($found !== null && enw_page_is_live($found)) {
        $returnKey = $found;
    }
}
$returnSlug = $returnKey !== null ? (enw_page_slug_for($returnKey, $target) ?? '') : '';

setcookie('enwires_lang', $target, time() + 60 * 60 * 24 * 365, '/');

$prefix = $GLOBALS['LANGUAGES'][$target]['prefix'];
$destination = '/' . $prefix . $returnSlug;

header('Location: ' . $destination, true, 302);
exit;
