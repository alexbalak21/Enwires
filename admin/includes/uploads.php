<?php
// Image upload validation + storage for the admin panel.

define('UPLOAD_DIR', dirname(__DIR__, 2) . '/assets/img');
define('MAX_UPLOAD_BYTES', 10 * 1024 * 1024); // 10MB

const ALLOWED_MIME_EXT = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

/**
 * Clean an SVG so it can be served from the site: only drawing elements and presentation attributes are
 * kept. Scripts, event handlers, foreignObject, external references and <a> are removed. Returns the
 * cleaned SVG text, or null when the file is not a usable SVG (or the PHP "dom" extension is missing).
 */
function enw_svg_sanitize($xml) {
    if (!class_exists('DOMDocument')) return null;
    $xml = preg_replace('/<!DOCTYPE\b(?:[^\[>]|\[.*?\])*>/is', '', (string) $xml);      // no DTD / entities
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok || !$doc->documentElement || strtolower($doc->documentElement->localName) !== 'svg') return null;

    $els = array_flip(['svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'defs', 'lineargradient',
        'radialgradient', 'stop', 'clippath', 'mask', 'use', 'title', 'desc', 'symbol', 'pattern', 'style', 'metadata']);
    $attrOk = function ($name) {
        $n = strtolower($name);
        if (strpos($n, 'on') === 0) return false;
        return (bool) preg_match('/^(d|fill|fill-rule|fill-opacity|stroke|stroke-[a-z]+|opacity|transform|viewbox|width|height|x|y|x1|x2|y1|y2|cx|cy|r|rx|ry|points|offset|'
            . 'stop-color|stop-opacity|gradientunits|gradienttransform|patternunits|patterntransform|clip-path|clip-rule|mask|class|id|style|version|xmlns|'
            . 'xmlns:xlink|preserveaspectratio|font-[a-z]+|text-anchor|letter-spacing|dx|dy|fx|fy|spreadmethod|href|xlink:href|role|aria-[a-z]+)$/', $n);
    };
    $cleanAttrs = function (DOMElement $el) use ($attrOk) {
        foreach (iterator_to_array($el->attributes) as $attr) {
            $an = $attr->nodeName;
            $v = $attr->nodeValue;
            $bad = !$attrOk($an) || preg_match('/javascript:|data:|expression|<|url\s*\((?!\s*[\x27"]?#)/i', $v);
            if (!$bad && in_array(strtolower($an), ['href', 'xlink:href'], true) && strpos(trim($v), '#') !== 0) $bad = true;   // only #internal references
            if ($bad) $el->removeAttribute($an);
        }
    };
    $walk = function (DOMNode $node) use (&$walk, $els, $cleanAttrs) {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || ($child->nodeType === XML_CDATA_SECTION_NODE && $node->localName !== 'style')) {
                $node->removeChild($child);
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) continue;
            $name = strtolower($child->localName);
            if (!isset($els[$name])) { $node->removeChild($child); continue; }
            if ($name === 'style') {                                   // CSS: no imports, no external urls, no scripts
                $css = $child->textContent;
                if (preg_match('/@import|expression|javascript|behavior|url\s*\((?!\s*[\x27"]?#)|<|\\\\/i', $css)) { $node->removeChild($child); continue; }
            }
            $cleanAttrs($child);
            $walk($child);
        }
    };
    $cleanAttrs($doc->documentElement);   // the <svg> element itself
    $walk($doc->documentElement);
    $out = $doc->saveXML($doc->documentElement);
    return ($out !== false && strlen($out) > 20) ? $out : null;
}

/**
 * Validate and store an uploaded file (one entry of $_FILES). Returns the
 * new filename (string) on success, or a WP_Error-ish array
 * ['error' => 'message'] on failure. Returns null if no file was actually
 * uploaded in this slot (not an error — most form submits won't include a
 * new file for most rows).
 */
function handle_image_upload($fileEntry) {
    if (!is_array($fileEntry) || !isset($fileEntry['error'])) {
        return null;
    }
    if ($fileEntry['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // nothing chosen for this row — not an error
    }
    if ($fileEntry['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Upload failed (error code ' . $fileEntry['error'] . ').'];
    }
    if ($fileEntry['size'] > MAX_UPLOAD_BYTES) {
        return ['error' => 'Image is too large (max 10MB).'];
    }
    if (!is_uploaded_file($fileEntry['tmp_name'])) {
        return ['error' => 'Upload failed validation.'];
    }

    // Trust the file's actual bytes, not the extension or the
    // browser-supplied Content-Type — both are trivially spoofable.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($fileEntry['tmp_name']);

    // SVG (logos, wordmarks): never stored as uploaded, only after the cleaner above.
    $head = (string) file_get_contents($fileEntry['tmp_name'], false, null, 0, 4096);
    if ($mime === 'image/svg+xml' || (in_array($mime, ['text/xml', 'text/plain', 'application/xml'], true) && stripos($head, '<svg') !== false)) {
        if ($fileEntry['size'] > 2 * 1024 * 1024) return ['error' => 'SVG is too large (max 2MB).'];
        $clean = enw_svg_sanitize((string) file_get_contents($fileEntry['tmp_name']));
        if ($clean === null) return ['error' => 'The SVG could not be read (or contained nothing drawable). The server needs the PHP "dom" extension to accept SVG.'];
        $safeName = trim((string) strtolower(preg_replace('/[^a-z0-9]+/i', '-', pathinfo($fileEntry['name'], PATHINFO_FILENAME))), '-');
        $svgName = ($safeName !== '' ? $safeName : 'image') . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.svg';
        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0750, true);
        return file_put_contents(UPLOAD_DIR . '/' . $svgName, $clean) !== false ? $svgName : ['error' => 'Could not save the SVG.'];
    }
    if (!isset(ALLOWED_MIME_EXT[$mime])) {
        return ['error' => 'Unsupported file type (' . htmlspecialchars($mime) . '). Use JPG, PNG, WebP or SVG.'];
    }
    $ext = ALLOWED_MIME_EXT[$mime];

    // Re-encode through GD rather than just copying the uploaded bytes —
    // this strips anything malicious embedded outside the actual image
    // data (a common trick for disguising non-image payloads as images)
    // and guarantees the file on disk is genuinely a well-formed image of
    // the claimed type.
    $image = @imagecreatefromstring(file_get_contents($fileEntry['tmp_name']));
    if ($image === false) {
        return ['error' => 'The file could not be read as a valid image.'];
    }

    $base = pathinfo($fileEntry['name'], PATHINFO_FILENAME);
    $safe = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $base));
    $safe = trim($safe, '-');
    if ($safe === '') {
        $safe = 'image';
    }
    $filename = $safe . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0750, true);
    }
    $destination = UPLOAD_DIR . '/' . $filename;

    $saved = false;
    switch ($ext) {
        case 'jpg':
            $saved = imagejpeg($image, $destination, 88);
            break;
        case 'png':
            $saved = imagepng($image, $destination, 6);
            break;
        case 'webp':
            $saved = function_exists('imagewebp') ? imagewebp($image, $destination, 88) : false;
            break;
    }
    imagedestroy($image);

    if (!$saved) {
        return ['error' => 'Could not save the uploaded image.'];
    }

    return $filename;
}

function is_upload_error($result) {
    return is_array($result) && isset($result['error']);
}

// --- Helpers for reading $_FILES entries posted with our bracket-naming
//     convention: name="upload[<dot.path>][<index>]" for gallery rows, and
//     name="upload_single[<dot.path>]" for single-image fields. ---

function get_uploaded_gallery_file($pathKey, $index) {
    if (!isset($_FILES['upload'])) return null;
    return [
        'name'     => $_FILES['upload']['name'][$pathKey][$index] ?? null,
        'type'     => $_FILES['upload']['type'][$pathKey][$index] ?? null,
        'tmp_name' => $_FILES['upload']['tmp_name'][$pathKey][$index] ?? null,
        'error'    => $_FILES['upload']['error'][$pathKey][$index] ?? UPLOAD_ERR_NO_FILE,
        'size'     => $_FILES['upload']['size'][$pathKey][$index] ?? 0,
    ];
}

function get_uploaded_single_file($pathKey) {
    if (!isset($_FILES['upload_single'])) return null;
    return [
        'name'     => $_FILES['upload_single']['name'][$pathKey] ?? null,
        'type'     => $_FILES['upload_single']['type'][$pathKey] ?? null,
        'tmp_name' => $_FILES['upload_single']['tmp_name'][$pathKey] ?? null,
        'error'    => $_FILES['upload_single']['error'][$pathKey] ?? UPLOAD_ERR_NO_FILE,
        'size'     => $_FILES['upload_single']['size'][$pathKey] ?? 0,
    ];
}
