<?php
// Safe HTML for editors.
//
// Two policies share one sanitizer (enw_sanitize_html):
//   inline  every text field of every block: bold, italic, underline, links, line breaks, <span> with an
//           approved style (size / colour / weight), superscript, subscript. Nothing else gets through.
//   block   the "HTML" block: paragraphs, headings, lists, tables, images, simple videos, sections ...
//           classes and a few safe style properties allowed. Scripts, iframes, forms, event handlers
//           and javascript: addresses are removed.
// Admins can switch the HTML block to "trusted" in admin/settings.php: the HTML is then printed exactly
// as typed (needed for third-party embeds and scripts). That also lets scripts run on the site, so only
// switch it on if you trust everyone who can log in.
//
// The sanitizer works on tags it recognises, never on regular expressions over the whole text: unknown
// tags are dropped, text is escaped, tags are re-balanced, attributes are rebuilt from an allowlist.

define('ENW_HTML_SETTINGS', dirname(__DIR__) . '/data/html-settings.json');

/** 'safe' (default) or 'trusted'. */
function enw_html_mode() {
    static $m = null;
    if ($m === null) {
        $d = is_file(ENW_HTML_SETTINGS) ? json_decode((string) @file_get_contents(ENW_HTML_SETTINGS), true) : null;
        $m = (is_array($d) && ($d['mode'] ?? '') === 'trusted') ? 'trusted' : 'safe';
    }
    return $m;
}

function enw_html_set_mode($mode) {
    @mkdir(dirname(ENW_HTML_SETTINGS), 0775, true);
    return @file_put_contents(ENW_HTML_SETTINGS, json_encode(['mode' => $mode === 'trusted' ? 'trusted' : 'safe']) . "\n", LOCK_EX) !== false;
}

/**
 * Named text styles offered in the editor's "Style" menu: key => [label, classes].
 * Their classes are in the compiled stylesheet (see the designer palette in assets/css/input.css).
 * Colours are left to the block on purpose (a light colour would vanish on a light section), except the
 * accent. Edit this list to match the brand guide, then keep the classes inside the palette (or rebuild).
 */
function enw_text_styles() {
    return [
        'subtitle' => ['Subtitle',          'text-xl font-semibold'],
        'lead'     => ['Lead text',         'text-lg'],
        'big'      => ['Big',               'text-3xl font-bold'],
        'small'    => ['Small',             'text-sm'],
        'accent'   => ['Accent colour',     'text-red font-semibold'],
        'label'    => ['Capitals label',    'text-sm font-semibold uppercase tracking-widest'],
    ];
}

/** Classes an editor may put on a <span> in a text field (everything the named styles use, plus sizes / weights / colours). */
function enw_inline_class_allowlist() {
    static $a = null;
    if ($a !== null) return $a;
    $a = [];
    foreach (enw_text_styles() as $s) foreach (explode(' ', $s[1]) as $c) $a[$c] = true;
    foreach (['xs', 'sm', 'base', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl'] as $x) $a['text-' . $x] = true;
    foreach (['light', 'normal', 'medium', 'semibold', 'bold'] as $x) $a['font-' . $x] = true;
    foreach (['red', 'red-dim', 'ink', 'ink-dim', 'ink-on-paper', 'ink-on-paper-dim', 'white', 'black'] as $x) $a['text-' . $x] = true;
    foreach (['uppercase', 'lowercase', 'capitalize', 'italic', 'underline', 'tracking-wide', 'tracking-wider', 'tracking-widest', 'leading-tight', 'leading-snug', 'leading-relaxed'] as $x) $a[$x] = true;
    return $a;
}

function enw_html_policy($name) {
    static $p = [];
    if (isset($p[$name])) return $p[$name];
    $link = ['href', 'target', 'title'];
    if ($name === 'inline') {
        return $p[$name] = [
            'tags' => ['strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 'br' => [], 'sup' => [], 'sub' => [], 'small' => [],
                       'a' => $link, 'span' => ['class']],
            'classes' => enw_inline_class_allowlist(), 'style' => false,
        ];
    }
    $common = ['class', 'id', 'title', 'style', 'lang', 'aria-label', 'aria-hidden'];
    $tags = [];
    foreach (['p', 'div', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'u', 's', 'small', 'sup', 'sub', 'mark',
              'code', 'pre', 'blockquote', 'hr', 'br', 'figure', 'figcaption', 'section', 'article', 'aside', 'header', 'footer', 'nav',
              'dl', 'dt', 'dd', 'details', 'summary', 'table', 'thead', 'tbody', 'tfoot', 'caption', 'abbr', 'cite', 'time'] as $t) $tags[$t] = $common;
    $tags['a'] = array_merge($common, $link);
    $tags['img'] = array_merge($common, ['src', 'alt', 'width', 'height', 'loading']);
    $tags['th'] = array_merge($common, ['colspan', 'rowspan', 'scope']);
    $tags['td'] = array_merge($common, ['colspan', 'rowspan']);
    $tags['tr'] = $common;
    $tags['video'] = array_merge($common, ['src', 'poster', 'controls', 'muted', 'loop', 'playsinline', 'preload', 'width', 'height']);
    $tags['source'] = ['src', 'type'];
    $tags['ol'] = array_merge($common, ['start']);
    return $p[$name] = ['tags' => $tags, 'classes' => null, 'style' => true];
}

/** Tags whose CONTENT is dropped too (it would otherwise show up as text). */
function enw_html_drop_content() {
    return ['script' => 1, 'style' => 1, 'iframe' => 1, 'object' => 1, 'embed' => 1, 'noscript' => 1, 'template' => 1,
            'textarea' => 1, 'title' => 1, 'head' => 1, 'svg' => 1, 'math' => 1, 'select' => 1, 'button' => 1];
}

function enw_html_void() {
    return ['br' => 1, 'hr' => 1, 'img' => 1, 'source' => 1, 'wbr' => 1];
}

function enw_html_escape_text($t) {
    // keep real entities (&mdash; &#39; ...), escape every other & and all < >
    $t = preg_replace('/&(?!(?:[a-zA-Z][a-zA-Z0-9]{1,31}|#[0-9]{1,7}|#[xX][0-9a-fA-F]{1,6});)/', '&amp;', $t);
    return str_replace(['<', '>'], ['&lt;', '&gt;'], $t);
}

/** A URL that is safe in href / src, or null. $allowMail lets mailto: and tel: through. */
function enw_html_url($v, $allowMail) {
    $v = trim(html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($v === '' || strlen($v) > 2000) return null;
    $probe = preg_replace('/[\x00-\x20\x7f-\x9f]+/u', '', $v);        // browsers ignore these inside "java\tscript:"
    if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.\-]*):/', (string) $probe, $m)) {
        $scheme = strtolower($m[1]);
        $ok = ['http', 'https'];
        if ($allowMail) { $ok[] = 'mailto'; $ok[] = 'tel'; }
        if (!in_array($scheme, $ok, true)) return null;
    } elseif (strpos((string) $probe, '//') === 0) {
        return null;                                                   // protocol-relative: be explicit
    }
    return $v;
}

/** Keep only harmless CSS declarations. */
function enw_html_style($v) {
    $allowed = ['color', 'background-color', 'font-size', 'font-weight', 'font-style', 'text-align', 'text-decoration', 'line-height',
                'letter-spacing', 'text-transform', 'margin', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right',
                'padding', 'padding-top', 'padding-bottom', 'padding-left', 'padding-right', 'width', 'max-width', 'height',
                'border-radius', 'opacity', 'display'];
    $out = [];
    foreach (explode(';', html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8')) as $decl) {
        $parts = explode(':', $decl, 2);
        if (count($parts) !== 2) continue;
        $prop = strtolower(trim($parts[0]));
        $val = trim($parts[1]);
        if (!in_array($prop, $allowed, true) || $val === '' || strlen($val) > 80) continue;
        if (!preg_match('/^[#a-zA-Z0-9\s.,%()\-+\/]*$/', $val) || preg_match('/url\s*\(|expression|javascript|@import/i', $val)) continue;
        if ($prop === 'display' && !in_array(strtolower($val), ['block', 'inline', 'inline-block', 'flex', 'none'], true)) continue;
        $out[] = $prop . ':' . $val;
    }
    return implode(';', $out);
}

function enw_html_attr_value($tag, $name, $val, array $policy) {
    switch ($name) {
        case 'href':   return enw_html_url($val, true);
        case 'src': case 'poster':
            return enw_html_url($val, false);
        case 'target': return $val === '_blank' ? '_blank' : null;
        case 'class':
            $toks = [];
            foreach (preg_split('/\s+/', trim(html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) as $c) {
                if ($c === '') continue;
                if ($policy['classes'] !== null ? isset($policy['classes'][$c]) : (preg_match('/^[A-Za-z0-9_\-:\/\.\[\]\(\)%#,&>*!@=+~^$|]{1,120}$/', $c) === 1)) $toks[] = $c;
            }
            return $toks ? implode(' ', array_slice($toks, 0, 40)) : null;
        case 'style':  if (!$policy['style']) return null; $s = enw_html_style($val); return $s !== '' ? $s : null;
        case 'id':     return preg_match('/^[A-Za-z][A-Za-z0-9_\-:.]{0,60}$/', $val) ? $val : null;
        case 'width': case 'height': case 'colspan': case 'rowspan': case 'start':
            return preg_match('/^[0-9]{1,4}%?$/', $val) ? $val : null;
        case 'loading': return in_array($val, ['lazy', 'eager'], true) ? $val : null;
        case 'preload': return in_array($val, ['none', 'metadata', 'auto'], true) ? $val : null;
        case 'scope':  return in_array($val, ['row', 'col', 'rowgroup', 'colgroup'], true) ? $val : null;
        case 'lang':   return preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})?$/', $val) ? $val : null;
        case 'type':   return preg_match('#^video/(mp4|webm)$#', $val) ? $val : null;
        case 'aria-hidden': return in_array($val, ['true', 'false'], true) ? $val : null;
        case 'controls': case 'muted': case 'loop': case 'playsinline':
            return '';
        case 'title': case 'alt': case 'aria-label':
            return mb_substr(html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, 300);
    }
    return null;
}

/** Sanitize $html with a policy (see enw_html_policy). */
function enw_sanitize_html($html, array $policy) {
    $html = (string) $html;
    $html = preg_replace('/<!--.*?-->|<!\[CDATA\[.*?\]\]>|<\?.*?\?>|<![a-zA-Z].*?>/s', '', $html);
    $parts = preg_split('/(<\/?[a-zA-Z][^<>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    $drop = enw_html_drop_content();
    $void = enw_html_void();
    $out = '';
    $stack = [];
    $skip = null;        // name of a tag whose content is being dropped
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) {                                       // text
            if ($skip === null) $out .= enw_html_escape_text($part);
            continue;
        }
        if (!preg_match('/^<(\/?)([a-zA-Z][a-zA-Z0-9]*)(.*?)\/?>$/s', $part, $m)) continue;
        $closing = $m[1] === '/';
        $tag = strtolower($m[2]);
        if ($skip !== null) {                                     // inside <script> ...: wait for its end
            if ($closing && $tag === $skip) $skip = null;
            continue;
        }
        if (!isset($policy['tags'][$tag])) {
            if (!$closing && isset($drop[$tag]) && substr(rtrim($part, '>'), -1) !== '/') $skip = $tag;
            continue;
        }
        if ($closing) {
            $pos = array_search($tag, array_reverse($stack, true), true);
            if ($pos === false) continue;                         // closing tag that was never opened
            while ($stack) {
                $t = array_pop($stack);
                $out .= '</' . $t . '>';
                if ($t === $tag) break;
            }
            continue;
        }
        $attrs = '';
        $allowed = $policy['tags'][$tag];
        $seen = [];
        $isBlank = false;
        if (preg_match_all('/([a-zA-Z][a-zA-Z0-9:_-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/', $m[3], $am, PREG_SET_ORDER)) {
            foreach ($am as $a) {
                $n = strtolower($a[1]);
                if (isset($seen[$n]) || !in_array($n, $allowed, true) || strpos($n, 'on') === 0) continue;
                $raw = isset($a[4]) ? $a[4] : (isset($a[3]) && $a[3] !== '' ? $a[3] : (isset($a[2]) ? $a[2] : ''));
                $v = enw_html_attr_value($tag, $n, $raw, $policy);
                if ($v === null) continue;
                $seen[$n] = true;
                if ($n === 'target') $isBlank = true;
                $attrs .= $v === '' && in_array($n, ['controls', 'muted', 'loop', 'playsinline'], true) ? ' ' . $n
                        : ' ' . $n . '="' . htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            }
        }
        if ($tag === 'a' && $isBlank) $attrs .= ' rel="noopener noreferrer"';
        if (isset($void[$tag])) {
            $out .= '<' . $tag . $attrs . '>';
        } else {
            $out .= '<' . $tag . $attrs . '>';
            $stack[] = $tag;
        }
    }
    while ($stack) $out .= '</' . array_pop($stack) . '>';
    return $out;
}

/** Text fields (headings, paragraphs, button labels ...). */
function enw_html_inline($s) {
    return enw_sanitize_html($s, enw_html_policy('inline'));
}

/** The HTML block. In "trusted" mode the editor's HTML is printed as typed. */
function enw_html_block($s) {
    if (enw_html_mode() === 'trusted') return (string) $s;
    return enw_sanitize_html($s, enw_html_policy('block'));
}
