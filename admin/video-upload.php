<?php
// Chunked, resumable video upload. A video is cut into pieces by the browser (admin/assets/video-upload.js),
// so it works even when PHP limits one request to a few MB. Steps (all POST, CSRF header, logged in):
//   action=init    {name, size}                -> {id, chunk}   checks type, size and free disk space
//   action=chunk   id, index, file=<piece>     -> {received}    writes the piece at its place (safe to repeat)
//   action=finish  {id}                        -> {name, ...}   checks the file really is mp4/webm, then publishes it
//   action=abort   {id}                        -> {}            forgets an unfinished upload
// The server does not convert videos.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/blocks-store.php';

bs_require_login_json();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    bs_json(['ok' => false, 'error' => 'POST only.'], 405);
}
if (!bs_verify_csrf_header()) {
    bs_json(['ok' => false, 'error' => 'Your session expired. Reload the page.'], 403);
}

define('VU_TMP', dirname(__DIR__) . '/data/video-tmp');
if (!is_dir(VU_TMP)) @mkdir(VU_TMP, 0775, true);
if (!is_dir(ENW_VIDEO_DIR)) @mkdir(ENW_VIDEO_DIR, 0775, true);

function vu_bytes($v) {
    $v = trim((string) $v);
    if ($v === '') return 0;
    $n = (float) $v;
    switch (strtolower(substr($v, -1))) { case 'g': $n *= 1024; // no break
        case 'm': $n *= 1024; // no break
        case 'k': $n *= 1024; }
    return (int) $n;
}
function vu_id($id) { return (is_string($id) && preg_match('/^[a-f0-9]{24}$/', $id)) ? $id : ''; }
function vu_meta($id) {
    $f = VU_TMP . '/' . $id . '.json';
    $m = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($m) ? $m : null;
}
function vu_cleanup() {   // forget uploads abandoned for more than a day
    foreach (glob(VU_TMP . '/*') ?: [] as $f) {
        if (is_file($f) && filemtime($f) < time() - 86400) @unlink($f);
    }
}
function vu_magic_ok($path, $ext) {
    $h = @file_get_contents($path, false, null, 0, 12);
    if ($h === false || strlen($h) < 12) return false;
    if ($ext === 'webm') return substr($h, 0, 4) === "\x1A\x45\xDF\xA3";      // EBML header
    return substr($h, 4, 4) === 'ftyp';                                        // ISO base media (mp4 / m4v)
}

$action = (string) ($_GET['action'] ?? '');

if ($action === 'init') {
    $body = json_decode((string) file_get_contents('php://input'), true);
    $name = is_array($body) ? (string) ($body['name'] ?? '') : '';
    $size = is_array($body) ? (int) ($body['size'] ?? 0) : 0;
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['mp4', 'webm'], true)) {
        bs_json(['ok' => false, 'error' => 'Only .mp4 and .webm videos are accepted. Convert yours first (see the tip below the upload button).'], 400);
    }
    if ($size <= 0) {
        bs_json(['ok' => false, 'error' => 'The file is empty.'], 400);
    }
    if ($size > ENW_VIDEO_MAX_MB * 1048576) {
        bs_json(['ok' => false, 'error' => 'This video is ' . round($size / 1048576) . ' MB; the limit is ' . ENW_VIDEO_MAX_MB . ' MB. Compress it first: a 2-minute video should be well under 100 MB.'], 400);
    }
    $free = @disk_free_space(VU_TMP);
    if ($free !== false && $free < $size * 2.2) {
        bs_json(['ok' => false, 'error' => 'Not enough free disk space on the server for this video.'], 507);
    }
    vu_cleanup();
    // One piece must fit in a single request: stay well under PHP's limits, between 256 KB and 8 MB.
    $limit = min(vu_bytes(ini_get('upload_max_filesize')) ?: PHP_INT_MAX, vu_bytes(ini_get('post_max_size')) ?: PHP_INT_MAX);
    $chunk = (int) max(262144, min(8 * 1048576, $limit - 262144));
    $id = bin2hex(random_bytes(12));
    file_put_contents(VU_TMP . '/' . $id . '.json', json_encode(['name' => $name, 'size' => $size, 'ext' => $ext, 'chunk' => $chunk, 'time' => time()]));
    bs_json(['ok' => true, 'id' => $id, 'chunk' => $chunk]);
}

if ($action === 'poster') {   // a picture of the video, captured by the browser at upload: assets/video/<name>.jpg
    $name = enw_clean_video_name($_POST['name'] ?? '');
    $file = $_FILES['file'] ?? null;
    if ($name === '' || !enw_video_exists($name) || !$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 1048576) {
        bs_json(['ok' => false, 'error' => 'No usable poster.'], 400);
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[2] !== IMAGETYPE_JPEG || !function_exists('imagecreatefromjpeg')) {
        bs_json(['ok' => false, 'error' => 'The poster must be a JPEG.'], 400);
    }
    $im = @imagecreatefromjpeg($file['tmp_name']);     // re-encoded: no metadata, no surprises
    if (!$im) bs_json(['ok' => false, 'error' => 'Unreadable poster.'], 400);
    $target = ENW_VIDEO_DIR . '/' . pathinfo($name, PATHINFO_FILENAME) . '.jpg';
    $ok = imagejpeg($im, $target, 82);
    imagedestroy($im);
    bs_json(['ok' => (bool) $ok]);
}

$id = vu_id($_POST['id'] ?? ($_GET['id'] ?? ''));
if ($action === 'finish' || $action === 'abort') {
    $body = json_decode((string) file_get_contents('php://input'), true);
    $id = vu_id(is_array($body) ? ($body['id'] ?? '') : '');
}
$meta = $id !== '' ? vu_meta($id) : null;
if (!$meta) {
    bs_json(['ok' => false, 'error' => 'Unknown or expired upload. Start again.'], 404);
}
$part = VU_TMP . '/' . $id . '.part';

if ($action === 'chunk') {
    $index = (int) ($_POST['index'] ?? -1);
    $file = $_FILES['file'] ?? null;
    if ($index < 0 || !$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        $why = $file ? (int) $file['error'] : -1;
        bs_json(['ok' => false, 'error' => $why === UPLOAD_ERR_INI_SIZE || $why === UPLOAD_ERR_FORM_SIZE ? 'A piece was larger than the server allows.' : 'The piece did not arrive. Try again.'], 400);
    }
    $offset = $index * $meta['chunk'];
    $len = (int) $file['size'];
    if ($len <= 0 || $len > $meta['chunk'] || $offset + $len > $meta['size']) {
        bs_json(['ok' => false, 'error' => 'Unexpected piece size.'], 400);
    }
    $in = fopen($file['tmp_name'], 'rb');
    $out = fopen($part, 'c+b');
    if (!$in || !$out) {
        bs_json(['ok' => false, 'error' => 'Could not write to the server (check that data/ is writable).'], 500);
    }
    fseek($out, $offset);
    stream_copy_to_stream($in, $out);
    fclose($in);
    fclose($out);
    clearstatcache(true, $part);
    bs_json(['ok' => true, 'received' => (int) filesize($part)]);
}

if ($action === 'abort') {
    @unlink($part);
    @unlink(VU_TMP . '/' . $id . '.json');
    bs_json(['ok' => true]);
}

if ($action === 'finish') {
    clearstatcache(true, $part);
    if (!is_file($part) || filesize($part) !== (int) $meta['size']) {
        bs_json(['ok' => false, 'error' => 'The upload is incomplete (' . (is_file($part) ? filesize($part) : 0) . ' of ' . $meta['size'] . ' bytes). Try again.'], 400);
    }
    if (!vu_magic_ok($part, $meta['ext'])) {
        @unlink($part);
        @unlink(VU_TMP . '/' . $id . '.json');
        bs_json(['ok' => false, 'error' => 'This file is not a valid ' . strtoupper($meta['ext']) . ' video.'], 400);
    }
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', pathinfo($meta['name'], PATHINFO_FILENAME)))), '-');
    $base = substr($base !== '' ? $base : 'video', 0, 40);
    $final = $base . '-' . bin2hex(random_bytes(3)) . '.' . $meta['ext'];
    if (!@rename($part, ENW_VIDEO_DIR . '/' . $final)) {
        if (!@copy($part, ENW_VIDEO_DIR . '/' . $final)) {
            bs_json(['ok' => false, 'error' => 'Could not save the video (check that assets/video/ is writable).'], 500);
        }
        @unlink($part);
    }
    @unlink(VU_TMP . '/' . $id . '.json');
    bs_json(['ok' => true, 'name' => $final, 'size' => (int) $meta['size'], 'videos' => enw_video_list()]);
}

bs_json(['ok' => false, 'error' => 'Unknown action.'], 400);
