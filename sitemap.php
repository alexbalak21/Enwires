<?php
// /sitemap.xml, built from the page registry: every published page that is not
// "noindex", in every language, with hreflang alternates. Reached through router.php.
require_once __DIR__ . '/includes/pages-core.php';
require_once __DIR__ . '/includes/config.php';

header('Content-Type: application/xml; charset=utf-8');
$base = rtrim(SITE_URL, '/');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
foreach (enw_pages_all() as $key => $p) {
    if (!$p['url'] || $p['status'] !== 'published' || $p['noindex']) continue;
    $urls = [];
    foreach (enw_page_langs() as $l) {
        $urls[$l] = $base . '/' . enw_lang_prefix($l) . (enw_page_slug_for($key, $l) ?? '');
    }
    foreach ($urls as $l => $u) {
        echo "  <url>\n    <loc>" . htmlspecialchars($u, ENT_XML1) . "</loc>\n";
        foreach ($urls as $l2 => $u2) {
            echo '    <xhtml:link rel="alternate" hreflang="' . htmlspecialchars($GLOBALS['LANGUAGES'][$l2]['html_lang'], ENT_XML1) . '" href="' . htmlspecialchars($u2, ENT_XML1) . '"/>' . "\n";
        }
        echo '    <xhtml:link rel="alternate" hreflang="x-default" href="' . htmlspecialchars($urls['en'], ENT_XML1) . '"/>' . "\n";
        echo "  </url>\n";
    }
}
echo "</urlset>\n";
