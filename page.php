<?php
// Generic template for every page made in the admin (/admin/pages.php).
// Reached through router.php (or the admin live preview), never directly.
if (!defined('ENWIRES_ROUTED') || !defined('ENWIRES_PAGE_KEY')) {
    header('Location: /', true, 302);
    exit;
}
if (!isset($lang)) { $lang = 'en'; }
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/contact-handler.php';

$pageKey = ENWIRES_PAGE_KEY;
$pageInfo = enw_page_get($pageKey);

// Title / description / keywords are edited in the page builder (Search engines panel).
// (t() returns the key itself when a text does not exist, hence the comparison.)
$metaText = function ($name) use ($pageKey) {
    $k = $pageKey . '.meta.' . $name;
    $v = t($k);
    return $v === $k ? '' : $v;
};
$pageTitle = $metaText('title');
if ($pageTitle === '') { $pageTitle = $pageInfo ? $pageInfo['label'] : ''; }
$pageDescription = $metaText('description');
if ($pageDescription === '') { unset($pageDescription); }
$pageKeywords = $metaText('keywords');
if ($pageKeywords === '') { unset($pageKeywords); }
// Social-share image: the first photo of the first "Photo with caption" block, if any.
$ogSrc = enw_first_image_src($pageKey, 'figure');
if ($ogSrc) { $pageImage = 'assets/img/' . $ogSrc; }
if ($pageInfo && ($pageInfo['noindex'] || $pageInfo['status'] !== 'published')) { $pageNoindex = true; }

// A contact-form block on this page needs the form to be processed.
enw_contact_handle($pageKey);

require_once __DIR__ . '/includes/header.php';
enw_render_blocks($pageKey);
?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
