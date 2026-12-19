<?php
// Designed blocks: a block whose markup is a TREE OF ELEMENTS built in /admin/block-designer.php.
//
//   node = { id, kind, tag, class, field, label, [item_tag, item_class], [children] }
//
//   kind     what it is                      what editors fill in
//   box      a container (div, section ...)  nothing (it holds other nodes)
//   heading  h1..h6                          a text
//   text     p / div / span                  a long text
//   button   a link styled by its classes    a label + a link target
//   image    an <img>                        a photo + its description
//   html     a box of editor-written HTML    HTML (cleaned: see html-core.php), translated per language
//   video    a <video>                       a video file + a poster image (mode: player or silent loop)
//   slot     a container that holds BLOCKS   other blocks, added in the page builder
//   repeat   a container repeated per item   a list of items (their texts)
//
// "class" is a list of Tailwind classes. The stylesheet is compiled, so a class only works once it
// is in assets/css/tailwind.css: tailwind scans content/block-types.json (see input.css), so any
// class typed in the designer is picked up by the next `npm run build:css`. The designer shows
// which classes are already compiled.
//
// The editor-facing fields are DERIVED from the tree (enw_design_fields), so nothing is declared twice.

define('ENW_DESIGN_MAX_NODES', 80);
define('ENW_DESIGN_MAX_DEPTH', 8);

function enw_design_kinds() {
    return ['box', 'heading', 'text', 'button', 'image', 'video', 'html', 'slot', 'repeat'];
}

/** Allowed HTML tags per kind (first = default). */
function enw_design_tags($kind) {
    $box = ['div', 'section', 'article', 'aside', 'header', 'footer', 'nav', 'figure', 'ul', 'ol', 'li', 'span'];
    return [
        'box'     => $box,
        'heading' => ['h2', 'h1', 'h3', 'h4', 'h5', 'h6'],
        'text'    => ['p', 'div', 'span', 'blockquote'],
        'button'  => ['a'],
        'image'   => ['img'],
        'video'   => ['video'],
        'html'    => ['div', 'section', 'article', 'aside', 'span'],
        'slot'    => ['div', 'section', 'article', 'aside', 'ul', 'ol'],
        'repeat'  => ['div', 'section', 'article', 'aside', 'ul', 'ol'],
    ][$kind] ?? ['div'];
}

function enw_design_clean_classes($s) {
    $out = [];
    foreach (preg_split('/\s+/', trim((string) $s)) as $tok) {
        // Tailwind tokens: letters, digits and  - _ : / . [ ] ( ) % # , & > * ! @ = + ~ ^ $ | and underscores
        if ($tok !== '' && strlen($tok) <= 120 && preg_match('/^[A-Za-z0-9_\-:\/\.\[\]\(\)%#,&>*!@=+~^$|]+$/', $tok)) {
            $out[] = $tok;
        }
    }
    return implode(' ', array_slice(array_values(array_unique($out)), 0, 60));
}

/**
 * Validate a tree coming from the designer. Unknown kinds/tags are dropped or defaulted, field names
 * made unique, the size capped. $inRepeat limits what an item template may contain.
 */
function enw_design_clean(array $nodes, array &$names = [], &$count = 0, $depth = 0, $inRepeat = false) {
    $out = [];
    if ($depth > ENW_DESIGN_MAX_DEPTH) return $out;
    foreach ($nodes as $n) {
        if (!is_array($n) || $count >= ENW_DESIGN_MAX_NODES) continue;
        $kind = $n['kind'] ?? '';
        if (!in_array($kind, enw_design_kinds(), true)) continue;
        if ($inRepeat && !in_array($kind, ['box', 'heading', 'text'], true)) continue;   // item templates: texts only
        $count++;
        $tags = enw_design_tags($kind);
        $tag = in_array($n['tag'] ?? '', $tags, true) ? $n['tag'] : $tags[0];
        $node = [
            'id'    => (isset($n['id']) && is_string($n['id']) && preg_match('/^[a-z0-9_]{1,20}$/', $n['id'])) ? $n['id'] : 'e' . $count,
            'kind'  => $kind,
            'tag'   => $tag,
            'class' => enw_design_clean_classes($n['class'] ?? ''),
        ];
        if (in_array($kind, ['heading', 'text', 'button', 'image', 'video', 'html', 'slot', 'repeat'], true)) {
            $field = (isset($n['field']) && is_string($n['field']) && preg_match('/^[a-z][a-z0-9_]{0,24}$/', $n['field'])) ? $n['field'] : '';
            if ($field === '' || isset($names[$field]) || isset($names[$field . '_link']) || isset($names[$field . '_poster']) || in_array($field, ['id', 'type', 'fields'], true)) {
                $base = $kind;
                $i = 1;
                do { $field = $base . '_' . $i++; } while (isset($names[$field]) || isset($names[$field . '_link']) || isset($names[$field . '_poster']));
            }
            $names[$field] = true;
            if ($kind === 'button') $names[$field . '_link'] = true;
            if ($kind === 'video') $names[$field . '_poster'] = true;
            $node['field'] = $field;
            $lab = isset($n['label']) && is_string($n['label']) ? trim($n['label']) : '';
            $node['label'] = $lab !== '' ? mb_substr($lab, 0, 60) : ucfirst($kind);
        }
        if ($kind === 'video') {
            $node['mode'] = (($n['mode'] ?? 'player') === 'loop') ? 'loop' : 'player';
        }
        if ($kind === 'repeat') {
            $it = $n['item_tag'] ?? 'div';
            $node['item_tag'] = in_array($it, ['div', 'li', 'article', 'section', 'figure'], true) ? $it : 'div';
            $node['item_class'] = enw_design_clean_classes($n['item_class'] ?? '');
            // Item fields live in their own scope, so their names only need to be unique inside the repeat.
            $inner = [];
            $node['children'] = enw_design_clean(is_array($n['children'] ?? null) ? $n['children'] : [], $inner, $count, $depth + 1, true);
        } elseif ($kind === 'box') {
            $node['children'] = enw_design_clean(is_array($n['children'] ?? null) ? $n['children'] : [], $names, $count, $depth + 1, $inRepeat);
        }
        $out[] = $node;
    }
    return $out;
}

/** Editor fields (registry format) derived from the tree. */
function enw_design_fields(array $nodes, $inRepeat = false) {
    $fields = [];
    foreach ($nodes as $n) {
        switch ($n['kind']) {
            case 'heading':
                $fields[] = ['name' => $n['field'], 'label' => $n['label'], 'type' => 'text'];
                break;
            case 'text':
                $fields[] = ['name' => $n['field'], 'label' => $n['label'], 'type' => 'textarea'];
                break;
            case 'button':
                $fields[] = ['name' => $n['field'], 'label' => $n['label'] . ' (label)', 'type' => 'text'];
                $fields[] = ['name' => $n['field'] . '_link', 'label' => $n['label'] . ' links to', 'type' => 'link', 'default' => 'contact.php'];
                break;
            case 'image':
                $fields[] = ['name' => $n['field'], 'label' => $n['label'], 'type' => 'image'];
                break;
            case 'html':
                $fields[] = ['name' => $n['field'], 'label' => $n['label'], 'type' => 'html'];
                break;
            case 'video':
                $fields[] = ['name' => $n['field'], 'label' => $n['label'], 'type' => 'video'];
                $fields[] = ['name' => $n['field'] . '_poster', 'label' => $n['label'] . ' (poster image)', 'type' => 'image', 'alt' => false];
                break;
            case 'slot':
                $fields[] = ['name' => $n['field'], 'label' => $n['label'], 'type' => 'blocks'];
                break;
            case 'repeat':
                $fields[] = ['name' => $n['field'], 'label' => $n['label'], 'type' => 'repeater', 'item_label' => 'Item',
                             'item_fields' => enw_design_fields($n['children'] ?? [], true)];
                break;
            case 'box':
                $fields = array_merge($fields, enw_design_fields($n['children'] ?? [], $inRepeat));
                break;
        }
    }
    return $fields;
}

/** Name of the first text field (the builder shows it as the block's summary). */
function enw_design_summary(array $nodes) {
    foreach (enw_design_fields($nodes) as $fd) {
        if ($fd['type'] === 'text' || $fd['type'] === 'textarea') return $fd['name'];
    }
    return null;
}

// --- rendering ---------------------------------------------------------------------

function enw_design_cls($class) {
    return $class !== '' ? ' class="' . enw_attr($class) . '"' : '';
}

/** Draw a list of nodes with the values of one scope ($vals = the block's fields, or one repeat item). */
function enw_design_render_nodes(array $nodes, array $vals, array $b, &$first) {
    foreach ($nodes as $n) {
        $attrs = '';
        if ($first) {            // the block's first element carries the id the live preview uses
            $attrs = enw_block_attrs($b);
            $first = false;
        }
        $tag = $n['tag'];
        $cls = enw_design_cls($n['class']);
        switch ($n['kind']) {
            case 'box':
                echo "<$tag$cls$attrs>";
                enw_design_render_nodes($n['children'] ?? [], $vals, $b, $first);
                echo "</$tag>\n";
                break;

            case 'heading':
                $v = (string) ($vals[$n['field']] ?? '');
                if ($v === '') { $first = $attrs !== '' ? true : $first; break; }
                echo "<$tag$cls$attrs>" . enw_rich($v) . "</$tag>\n";
                break;

            case 'text':
                $v = (string) ($vals[$n['field']] ?? '');
                if ($v === '') { $first = $attrs !== '' ? true : $first; break; }
                if ($tag === 'p') {
                    $paras = enw_paras($v);
                    foreach ($paras as $i => $para) {
                        echo "<p$cls" . ($i === 0 ? $attrs : '') . ">$para</p>\n";
                    }
                } else {
                    echo "<$tag$cls$attrs>" . str_replace("\n", '<br>', enw_rich($v)) . "</$tag>\n";
                }
                break;

            case 'button':
                $label = (string) ($vals[$n['field']] ?? '');
                if ($label === '') { $first = $attrs !== '' ? true : $first; break; }
                $href = enw_link_href($vals[$n['field'] . '_link'] ?? 'contact.php');
                echo "<a$cls$attrs href=\"" . enw_attr($href) . '">' . enw_rich($label) . "</a>\n";
                break;

            case 'image':
                $img = (isset($vals[$n['field']]) && is_array($vals[$n['field']])) ? $vals[$n['field']] : ['src' => '', 'alt' => ''];
                if (($img['src'] ?? '') === '') { $first = $attrs !== '' ? true : $first; break; }
                echo "<img$cls$attrs src=\"" . enw_img_src($img['src']) . '" alt="' . enw_attr($img['alt'] ?? '') . "\" loading=\"lazy\">\n";
                break;

            case 'html':
                $h = (string) ($vals[$n['field']] ?? '');
                if ($h === '') { $first = $attrs !== '' ? true : $first; break; }
                echo "<$tag$cls$attrs>" . enw_html_block($h) . "</$tag>\n";
                break;

            case 'video':
                $media = enw_video_html((array) ($vals[$n['field']] ?? []), (array) ($vals[$n['field'] . '_poster'] ?? []), $n['mode'] ?? 'player', $n['class']);
                if ($media === '') { $first = $attrs !== '' ? true : $first; break; }
                echo '<div class="relative"' . $attrs . '>' . $media . "</div>\n";
                break;

            case 'slot':
                echo "<$tag$cls$attrs>";
                $kids = (isset($vals[$n['field']]) && is_array($vals[$n['field']])) ? $vals[$n['field']] : [];
                foreach ($kids as $kid) {
                    enw_render_block($kid);
                }
                if (!$kids && defined('ENW_DESIGN_PREVIEW')) {
                    echo '<div style="border:2px dashed #FF1400;color:#FF1400;padding:18px;text-align:center;font:14px sans-serif">Slot “' . htmlspecialchars($n['label'], ENT_QUOTES) . '”: blocks added in the page builder appear here</div>';
                }
                echo "</$tag>\n";
                break;

            case 'repeat':
                echo "<$tag$cls$attrs>";
                $items = (isset($vals[$n['field']]) && is_array($vals[$n['field']])) ? $vals[$n['field']] : [];
                $itag = $n['item_tag'];
                foreach ($items as $item) {
                    echo "<$itag" . enw_design_cls($n['item_class']) . '>';
                    $noFirst = false;   // items never carry the block id
                    enw_design_render_nodes($n['children'] ?? [], is_array($item) ? $item : [], $b, $noFirst);
                    echo "</$itag>\n";
                }
                echo "</$tag>\n";
                break;
        }
    }
}

/** Draw a whole designed block. */
function enw_design_render(array $tree, array $fields, array $b) {
    $first = true;
    enw_design_render_nodes($tree, $fields, $b, $first);
}
