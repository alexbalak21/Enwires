<?php
// Renders ONE block type with sample content, for the block library (admin/blocks.php).
// It draws the real public page template with a single block, so what you see is what
// visitors would get. Nothing is saved.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/block-types-store.php';

if (!admin_is_logged_in()) {
    http_response_code(401);
    exit('Logged out.');
}
$type = (string) ($_GET['type'] ?? '');
$types = enw_block_types();
if (!isset($types[$type])) {
    http_response_code(400);
    exit('Unknown block.');
}
$img = '';
foreach (glob(dirname(__DIR__) . '/assets/img/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [] as $f) {
    if (stripos(basename($f), 'logo') === false && stripos(basename($f), 'iso') === false) { $img = basename($f); break; }
}

define('ENWIRES_PREVIEW', true);
define('ENWIRES_ROUTED', true);
define('ENWIRES_PAGE_KEY', 'home');
define('ENWIRES_PAGE_FILE', 'index.php');
$lang = 'en';
// ?o[columns]=4&o[bg]=paper overrides layout options; ?len=long uses longer sample text.
$overrides = (isset($_GET['o']) && is_array($_GET['o'])) ? array_map('strval', array_filter($_GET['o'], 'is_scalar')) : [];
$GLOBALS['__enw_preview_blocks']['home'] = [[
    'id' => 'b_preview', 'type' => $type,
    'fields' => bt_sample_fields($types[$type]['fields'], $img, ($_GET['len'] ?? '') === 'long', $overrides),
]];
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';

ob_start();
require dirname(__DIR__) . '/index.php';
$html = ob_get_clean();
// Only the block: hide the site header and footer.
echo str_replace('</head>', '<style>body>header,body>footer{display:none!important}*{animation:none!important}</style></head>', $html);
