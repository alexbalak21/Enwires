<?php
// Public-side block rendering. Loaded by config.php, so index.php and
// product.php can simply call enw_render_blocks('home' | 'product').

require_once __DIR__ . '/blocks-core.php';

// --- Output helpers ------------------------------------------------------

/**
 * Safe rich text. Everything is HTML-escaped first, then a tiny allow-list
 * is switched back on: the entities editors already type (&mdash; &ndash;
 * &times; ...) and <strong>, <em>, <br>. Nothing else (no scripts, no
 * links, no attributes) can get through.
 */
function enw_rich($s) {
    $s = htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $s = preg_replace(
        '/&amp;(#[0-9]{1,6}|#x[0-9a-fA-F]{1,6}|mdash|ndash|times|nbsp|hellip|rsquo|lsquo|rdquo|ldquo|amp|copy|reg|trade|deg|plusmn|middot|laquo|raquo);/',
        '&$1;',
        $s
    );
    $s = preg_replace('/&lt;(strong|em)&gt;/i', '<$1>', $s);
    $s = preg_replace('/&lt;\/(strong|em)&gt;/i', '</$1>', $s);
    $s = preg_replace('/&lt;br\s*\/?&gt;/i', '<br>', $s);
    return $s;
}

/** Safe value for an HTML attribute (entities like &mdash; become real characters). */
function enw_attr($s) {
    $s = html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function enw_img_src($file) {
    return enw_attr(ASSETS_URL . 'assets/img/' . $file);
}

/** 'bg' | 'charcoal' | 'paper'  =>  CSS class used by style.css */
function enw_band($value) {
    $map = ['bg' => 'band-bg', 'charcoal' => 'band-charcoal', 'paper' => 'band-paper'];
    return $map[$value] ?? 'band-bg';
}

/** Link value ('product.php' or 'page:<key>') => clean URL in the current language. */
function enw_link_href($value) {
    if (strpos((string) $value, 'page:') === 0) {
        $key = substr($value, 5);
        return enw_page_get($key) ? enw_page_url($key) : PAGE_BASE;
    }
    foreach (enw_site_pages() as $key => $p) {
        if ($p['file'] === $value && $p['slug'] !== null) {
            return enw_page_url($key);
        }
    }
    return PAGE_BASE;
}

/** A multi-line text => list of safe rich-text paragraphs (a blank line starts a new one). */
function enw_paras($text) {
    $out = [];
    foreach (preg_split('/\n{2,}/', trim((string) $text)) as $para) {
        $para = trim($para);
        if ($para !== '') $out[] = str_replace("\n", '<br>', enw_rich($para));
    }
    return $out;
}

function enw_block_attrs(array $b) {
    return ' data-block-id="' . enw_attr($b['id']) . '" data-block-type="' . enw_attr($b['type']) . '"';
}

// --- Loading + rendering -------------------------------------------------

/**
 * Blocks of a page for the CURRENT language, with English fallback applied.
 * In the admin live preview, the unsaved draft is used instead.
 */
function enw_page_blocks($page) {
    if (defined('ENWIRES_PREVIEW') && isset($GLOBALS['__enw_preview_blocks'][$page])) {
        return $GLOBALS['__enw_preview_blocks'][$page];
    }
    $blocks = enw_page_resolved($page, CURRENT_LANG);
    return enw_apply_fallback($blocks, enw_page_resolved($page, 'en'), CURRENT_LANG);
}

/** First image src found in a block of the given type (used for og:image). */
function enw_first_image_src($page, $type) {
    foreach (enw_page_blocks($page) as $b) {
        $b = enw_resolve_ref($b);
        if ($b === null || $b['type'] !== $type) continue;
        foreach ($b['fields'] as $v) {
            if (is_array($v) && isset($v['src']) && $v['src'] !== '') {
                return $v['src'];
            }
        }
    }
    return null;
}

/**
 * A "reusable block" (type 'ref') => the shared block it points at, wearing the id of the
 * block on the page (so the builder preview still selects the right one).
 * Any other block is returned unchanged. null = the shared block no longer exists.
 */
function enw_resolve_ref(array $b) {
    if ($b['type'] !== 'ref') {
        return $b;
    }
    $target = $b['fields']['target'] ?? '';
    foreach (enw_page_blocks('library') as $lb) {
        if ($lb['id'] === $target && $lb['type'] !== 'ref') {
            return ['id' => $b['id'], 'type' => $lb['type'], 'fields' => $lb['fields']];
        }
    }
    return null;
}

/** Draw one block (also used for the blocks inside a slot of a designed block). */
function enw_render_block(array $b) {
    $b = enw_resolve_ref($b);
    if ($b === null) return;
    $def = enw_block_types()[$b['type']] ?? null;
    if ($def && !empty($def['design'])) {          // designed block: draw its element tree
        enw_design_render($def['design'], $b['fields'], $b);
        return;
    }
    // Custom types made from a preset are drawn by the preset's template.
    $tpl = ($def && !empty($def['preset'])) ? 'preset-' . $def['preset'] : $b['type'];
    $file = __DIR__ . '/blocks/' . $tpl . '.php';
    if (!is_file($file)) return;
    $f = $b['fields'];
    include $file;
}

function enw_render_blocks($page) {
    if (!enw_structure_exists() && enw_page_defaults($page) === null) {
        error_log('Enwires: content/structure.json is missing — run /admin/migrate-blocks.php once.');
    }
    echo '<main data-enw-blocks>' . "\n";
    foreach (enw_page_blocks($page) as $b) {
        enw_render_block($b);
    }
    echo '</main>' . "\n";
}
