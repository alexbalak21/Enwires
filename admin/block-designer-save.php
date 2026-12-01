<?php
// AJAX endpoint: create or update a designed block from the block designer.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/block-types-store.php';

bs_require_login_json();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    bs_json(['ok' => false, 'error' => 'POST only.'], 405);
}
if (!bs_verify_csrf_header()) {
    bs_json(['ok' => false, 'error' => 'Your session expired. Reload the page (your design is kept in this tab until then).'], 403);
}
$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body) || !isset($body['label'], $body['design']) || !is_array($body['design'])) {
    bs_json(['ok' => false, 'error' => 'Invalid request.'], 400);
}
$key = isset($body['key']) ? (string) $body['key'] : '';
$r = $key !== ''
    ? bt_design_update($key, $body['label'], (string) ($body['description'] ?? ''), $body['design'])
    : bt_design_create($body['label'], (string) ($body['description'] ?? ''), $body['design']);
if ($r['ok']) {
    $custom = enw_block_types_custom(true);
    $r['design'] = $custom[$r['key']]['design'];   // what was really stored (names made unique, classes cleaned)
}
bs_json($r, $r['ok'] ? 200 : 400);
