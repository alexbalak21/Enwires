<?php
// Draws one saved version of a page (read-only, never saved): history.php shows it in an iframe.
//   history-preview.php?page=product&v=<version id>&lang=fr
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/history-store.php';
require_once dirname(__DIR__) . '/includes/layout-core.php';

if (!admin_is_logged_in()) {
    http_response_code(401);
    exit('Logged out.');
}
$page = (string) ($_GET['page'] ?? '');
$lang = (string) ($_GET['lang'] ?? 'en');
$sitePages = enw_site_pages();
$snap = isset($sitePages[$page]) ? hs_load($page, $_GET['v'] ?? '') : null;
if (!$snap || !cs_valid_lang($lang)) {
    http_response_code(400);
    exit('Bad request.');
}
define('ENWIRES_PREVIEW', true);
define('ENWIRES_ROUTED', true);
define('ENWIRES_PAGE_KEY', $page);
define('ENWIRES_PAGE_FILE', $sitePages[$page]['file']);
$GLOBALS['__enw_preview_blocks'][$page] = hs_preview_blocks($snap, $lang);
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
require dirname(__DIR__) . '/' . ENWIRES_PAGE_FILE;
