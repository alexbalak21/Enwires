<?php
// Admin-side storage for custom block types (content/block-types.json).
require_once __DIR__ . '/pages-store.php';
require_once dirname(__DIR__, 2) . '/includes/block-types-core.php';

define('BT_MAX_TYPES', 40);

function bt_save(array $types) {
    $ok = ps_write(ENW_BLOCK_TYPES_FILE, 'block-types', ['version' => 1, 'types' => $types]);
    enw_block_types_custom(true);
    return $ok;
}

/** How many blocks of each type exist across all pages: type => [page label, ...]. */
function bt_usage() {
    $pages = enw_pages_all();
    $out = [];
    foreach (enw_structure_load() as $pk => $blocks) {
        if (!is_array($blocks)) continue;
        enw_walk_structure($blocks, function ($sb) use (&$out, $pk, $pages) {
            if (isset($sb['type'])) $out[$sb['type']][$pk] = $pages[$pk]['label'] ?? $pk;
        });
    }
    return $out;
}

/** Turn posted form data into a clean stored type (or an error). */
function bt_clean_input(array $in, $existingPreset = null) {
    $presets = enw_block_presets();
    $preset = $existingPreset ?? (string) ($in['preset'] ?? '');
    if (!isset($presets[$preset])) {
        return ['ok' => false, 'error' => 'Choose a layout.'];
    }
    $label = trim((string) ($in['label'] ?? ''));
    if ($label === '' || mb_strlen($label) > 60) {
        return ['ok' => false, 'error' => 'Give the block a name (60 characters at most).'];
    }
    $pr = $presets[$preset];
    $parts = [];
    foreach (($in['parts'] ?? []) as $id) {
        if (is_string($id) && isset($pr['parts'][$id])) $parts[] = $id;
    }
    $labels = [];
    foreach (($in['labels'] ?? []) as $fname => $lab) {
        $lab = trim((string) $lab);
        if ($lab === '') continue;
        foreach ($pr['fields'] as $fd) {
            if ($fd['name'] === $fname && $lab !== $fd['label']) $labels[$fname] = mb_substr($lab, 0, 80);
        }
    }
    $options = [];
    foreach ($pr['options'] as $opt) {
        $v = $in['options'][$opt['name']] ?? $opt['default'];
        $options[$opt['name']] = (is_string($v) && isset($opt['options'][$v])) ? $v : $opt['default'];
    }
    return ['ok' => true, 'type' => [
        'label' => $label,
        'description' => mb_substr(trim((string) ($in['description'] ?? '')), 0, 200),
        'preset' => $preset, 'parts' => $parts, 'labels' => $labels, 'options' => $options,
    ]];
}

function bt_key_from_label($label) {
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label))), '_');
    if ($slug === '' || !preg_match('/^[a-z]/', $slug)) $slug = 'block_' . $slug;
    $slug = substr($slug, 0, 26);
    $builtin = array_filter(enw_block_types(), fn($t) => empty($t['custom']));
    $base = $slug;
    for ($i = 2; $i < 100; $i++) {
        if (enw_valid_block_type_key($slug) && !isset($builtin[$slug]) && !isset(enw_block_types_custom()[$slug])) return $slug;
        $slug = $base . '_' . $i;
    }
    return null;
}

function bt_create(array $in) {
    $custom = enw_block_types_custom();
    if (count($custom) >= BT_MAX_TYPES) return ['ok' => false, 'error' => 'Too many custom blocks (' . BT_MAX_TYPES . ' at most).'];
    $r = bt_clean_input($in);
    if (!$r['ok']) return $r;
    $key = bt_key_from_label($r['type']['label']);
    if ($key === null) return ['ok' => false, 'error' => 'Could not create an internal name. Try another name.'];
    $custom[$key] = $r['type'];
    return bt_save($custom) ? ['ok' => true, 'key' => $key] : ['ok' => false, 'error' => 'Could not write content/block-types.json (check that it is writable).'];
}

/** The layout of an existing type cannot change (blocks already use its fields). */
function bt_update($key, array $in) {
    $custom = enw_block_types_custom();
    if (!isset($custom[$key])) return ['ok' => false, 'error' => 'Unknown block.'];
    $r = bt_clean_input($in, $custom[$key]['preset']);
    if (!$r['ok']) return $r;
    // Switching a part off hides its field in the builder; text already typed is kept, just not shown.
    $custom[$key] = $r['type'];
    return bt_save($custom) ? ['ok' => true] : ['ok' => false, 'error' => 'Could not write content/block-types.json.'];
}

function bt_delete($key) {
    $custom = enw_block_types_custom();
    if (!isset($custom[$key])) return ['ok' => false, 'error' => 'Unknown block.'];
    $use = bt_usage()[$key] ?? [];
    if ($use) {
        return ['ok' => false, 'error' => 'This block is still used on: ' . implode(', ', array_values($use)) . '. Remove it from those pages first.'];
    }
    unset($custom[$key]);
    return bt_save($custom) ? ['ok' => true] : ['ok' => false, 'error' => 'Could not write content/block-types.json.'];
}

/** Sample content for a type, to draw a preview. */
function bt_sample_fields(array $fields, $imageSrc, $long = false, array $overrides = []) {
    $out = [];
    $more = $long ? ' Longer sample text, to see how this block copes with more words: it should wrap cleanly, keep its spacing and stay easy to read on small screens.' : '';
    foreach ($fields as $fd) {
        $n = $fd['name'];
        switch ($fd['type']) {
            case 'text':     $out[$n] = $fd['label'] . ($long ? ' with a much longer title that runs over several lines' : ''); break;
            case 'textarea': $out[$n] = 'Sample text for “' . $fd['label'] . '”. Replace it with your own content.' . $more; break;
            case 'select':
                $v = $overrides[$n] ?? null;
                $out[$n] = (is_string($v) && array_key_exists($v, $fd['options'])) ? $v : ($fd['default'] ?? array_key_first($fd['options']));
                break;
            case 'link':     $out[$n] = $fd['default'] ?? 'contact.php'; break;
            case 'checkbox': $out[$n] = !empty($fd['default']); break;
            case 'blocks':   $out[$n] = []; break;
            case 'html':     $out[$n] = '<h3>Sample HTML</h3><p>This is <strong>your own HTML</strong>, with a <a href="/">link</a>.</p><ul><li>First point</li><li>Second point</li></ul>'; break;
            case 'video':    $v0 = enw_video_list(); $out[$n] = ['src' => $v0 ? $v0[0]['name'] : '', 'label' => '']; break;
            case 'image':    $out[$n] = ['src' => $imageSrc, 'alt' => 'Sample']; break;
            case 'gallery':  $out[$n] = [['src' => $imageSrc, 'alt' => 'Sample'], ['src' => $imageSrc, 'alt' => 'Sample'], ['src' => $imageSrc, 'alt' => 'Sample']]; break;
            case 'repeater':
                $out[$n] = [];
                for ($i = 1; $i <= ($long ? 5 : 3); $i++) {
                    $row = [];
                    foreach (($fd['item_fields'] ?? []) as $sub) {
                        $row[$sub['name']] = $sub['type'] === 'textarea' ? 'Short sample text for this item.' . $more : ($sub['label'] . ' ' . $i);
                    }
                    $out[$n][] = $row;
                }
                break;
            default: $out[$n] = '';
        }
    }
    return $out;
}

// --- Block designer ---------------------------------------------------------------

/** Every class that exists in the compiled stylesheet (assets/css/tailwind.css), as class => true. */
function bt_compiled_classes() {
    static $set = null;
    if ($set !== null) return $set;
    $set = [];
    $file = dirname(__DIR__, 2) . '/assets/css/tailwind.css';
    $css = is_file($file) ? (string) file_get_contents($file) : '';
    if (preg_match_all('/\.((?:[A-Za-z0-9_-]|\\\\.)+)/', $css, $m)) {
        foreach ($m[1] as $c) {
            $c = preg_replace('/\\\\(.)/s', '$1', $c);
            if ($c !== '' && !ctype_digit($c[0])) $set[$c] = true;
        }
    }
    return $set;
}

/** Create a designed block from the designer. */
function bt_design_create($label, $description, array $tree) {
    $custom = enw_block_types_custom();
    if (count($custom) >= BT_MAX_TYPES) return ['ok' => false, 'error' => 'Too many custom blocks (' . BT_MAX_TYPES . ' at most).'];
    $r = bt_design_clean($label, $description, $tree);
    if (!$r['ok']) return $r;
    $key = bt_key_from_label($r['type']['label']);
    if ($key === null) return ['ok' => false, 'error' => 'Could not create an internal name. Try another name.'];
    $custom[$key] = $r['type'];
    return bt_save($custom) ? ['ok' => true, 'key' => $key] : ['ok' => false, 'error' => 'Could not write content/block-types.json (check that it is writable).'];
}

function bt_design_update($key, $label, $description, array $tree) {
    $custom = enw_block_types_custom();
    if (!isset($custom[$key]) || $custom[$key]['preset'] !== 'design') return ['ok' => false, 'error' => 'Unknown designed block.'];
    $r = bt_design_clean($label, $description, $tree);
    if (!$r['ok']) return $r;
    $custom[$key] = $r['type'];
    return bt_save($custom) ? ['ok' => true, 'key' => $key] : ['ok' => false, 'error' => 'Could not write content/block-types.json.'];
}

function bt_design_clean($label, $description, array $tree) {
    $label = trim((string) $label);
    if ($label === '' || mb_strlen($label) > 60) return ['ok' => false, 'error' => 'Give the block a name (60 characters at most).'];
    $names = [];
    $count = 0;
    $clean = enw_design_clean($tree, $names, $count);
    if (!$clean) return ['ok' => false, 'error' => 'The block is empty: add at least one element.'];
    return ['ok' => true, 'type' => [
        'label' => $label, 'description' => mb_substr(trim((string) $description), 0, 200),
        'preset' => 'design', 'design' => $clean,
    ]];
}

/** Starting points for the designer. Built-in blocks map to the starter that imitates them. */
function bt_design_starters() {
    $n = function ($kind, $tag, $class, $field = null, $label = null, array $kids = null, array $extra = []) {
        $x = ['kind' => $kind, 'tag' => $tag, 'class' => $class];
        if ($field !== null) { $x['field'] = $field; $x['label'] = $label; }
        if ($kids !== null) $x['children'] = $kids;
        return $x + $extra;
    };
    $sectionHead = fn($kids) => $n('box', 'div', 'section-head', null, null, $kids);

    return [
        'blank' => ['name' => 'Blank section', 'description' => 'A section with a heading and a text. Start from scratch.', 'builtin' => '',
            'tree' => [$n('box', 'section', 'band band-bg', null, null, [
                $n('box', 'div', 'wrap', null, null, [
                    $n('heading', 'h2', 'text-[length:clamp(1.6rem,3vw,2.2rem)]', 'heading', 'Heading'),
                    $n('text', 'p', '', 'text', 'Text'),
                ])])]],
        'video' => ['name' => 'Video section', 'description' => 'A heading, text and a video (player or silent loop).', 'builtin' => '',
            'tree' => [$n('box', 'section', 'band band-charcoal', null, null, [
                $n('box', 'div', 'wrap', null, null, [
                    $n('heading', 'h2', 'mb-6 text-[length:clamp(1.6rem,3vw,2.2rem)]', 'heading', 'Heading'),
                    $n('video', 'video', 'aspect-video w-full object-cover', 'video', 'Video', null, ['mode' => 'player']),
                ])])]],
        'container' => ['name' => 'Container for other blocks', 'description' => 'A heading and a slot: add any blocks inside it from the page builder.', 'builtin' => '',
            'tree' => [$n('box', 'section', 'band band-charcoal', null, null, [
                $n('box', 'div', 'wrap', null, null, [
                    $n('heading', 'h2', 'mb-8 text-[length:clamp(1.6rem,3vw,2.2rem)]', 'heading', 'Heading'),
                    $n('slot', 'div', 'grid gap-6', 'content', 'Blocks inside'),
                ])])]],
        'section' => ['name' => 'Text section with button', 'description' => 'Heading, text and a button.', 'builtin' => '',
            'tree' => [$n('box', 'section', 'band band-bg', null, null, [
                $n('box', 'div', 'wrap', null, null, [
                    $n('heading', 'h2', 'text-[length:clamp(1.6rem,3vw,2.2rem)]', 'heading', 'Heading'),
                    $n('text', 'p', '', 'text', 'Text'),
                    $n('box', 'div', 'mt-6', null, null, [$n('button', 'a', 'btn btn-primary', 'button', 'Button')]),
                ])])]],
        'hero' => ['name' => 'Hero (copy)', 'description' => 'A big opening section: eyebrow, headline, text and two buttons.', 'builtin' => 'hero',
            'tree' => [$n('box', 'section', 'hero', null, null, [
                $n('box', 'div', 'wrap animate-fade-up pb-16', null, null, [
                    $n('text', 'p', 'mb-3.5 max-w-[46ch] font-display text-[1.15rem] text-ink-dim', 'eyebrow', 'Eyebrow'),
                    $n('heading', 'h1', 'max-w-[14ch] text-[length:clamp(2.2rem,5.2vw,4rem)] text-ink', 'headline', 'Headline'),
                    $n('text', 'p', 'max-w-[46ch] text-[1.15rem] text-ink-dim', 'text', 'Text'),
                    $n('box', 'div', 'mt-7 flex flex-wrap gap-4', null, null, [
                        $n('button', 'a', 'btn btn-primary', 'primary', 'Primary button'),
                        $n('button', 'a', 'btn btn-ghost', 'secondary', 'Secondary button'),
                    ]),
                ])])]],
        'page-intro' => ['name' => 'Page intro (copy)', 'description' => 'Compact title block for inner pages.', 'builtin' => 'page-intro',
            'tree' => [$n('box', 'section', 'band band-charcoal pt-16 pb-14', null, null, [
                $n('box', 'div', 'wrap', null, null, [
                    $n('text', 'p', 'mb-3.5 font-display text-[.95rem] text-red', 'eyebrow', 'Eyebrow'),
                    $n('heading', 'h1', 'max-w-[16ch] text-[length:clamp(2rem,4.5vw,3.2rem)]', 'heading', 'Title'),
                    $n('text', 'p', 'max-w-[56ch] text-[1.1rem] text-ink-dim', 'text', 'Text'),
                ])])]],
        'cta' => ['name' => 'Call to action (copy)', 'description' => 'Closing heading, text and a button.', 'builtin' => 'cta',
            'tree' => [$n('box', 'section', 'band band-paper', null, null, [
                $n('box', 'div', 'wrap text-left', null, null, [
                    $n('heading', 'h2', 'text-[1.6rem]', 'heading', 'Heading'),
                    $n('text', 'p', 'text-ink-dim', 'text', 'Text'),
                    $n('button', 'a', 'btn btn-primary', 'button', 'Button'),
                ])])]],
        'cards' => ['name' => 'Cards list (copy)', 'description' => 'A heading and a list of short title + text rows.', 'builtin' => 'card-list',
            'tree' => [$n('box', 'section', 'band band-bg', null, null, [
                $n('box', 'div', 'wrap', null, null, [
                    $sectionHead([$n('heading', 'h2', '', 'heading', 'Heading')]),
                    $n('repeat', 'ul', 'm-0 max-w-[68ch] list-none p-0', 'items', 'Cards', [
                        $n('heading', 'h3', 'm-0 text-[1.05rem] text-ink', 'title', 'Title'),
                        $n('text', 'p', 'm-0 text-ink-dim', 'text', 'Text'),
                    ], ['item_tag' => 'li', 'item_class' => 'grid grid-cols-[160px_1fr] gap-6 border-t border-line py-[26px] last:border-b max-[620px]:grid-cols-[1fr] max-[620px]:gap-2']),
                ])])]],
        'photo-text' => ['name' => 'Photo + text (copy)', 'description' => 'A photo next to a heading and text.', 'builtin' => 'figure',
            'tree' => [$n('box', 'section', 'band band-paper', null, null, [
                $n('box', 'div', 'wrap split items-center', null, null, [
                    $n('image', 'img', 'h-auto w-full', 'image', 'Photo'),
                    $n('box', 'div', '', null, null, [
                        $n('heading', 'h2', 'text-[length:clamp(1.6rem,3vw,2.2rem)]', 'heading', 'Heading'),
                        $n('text', 'p', '', 'text', 'Text'),
                    ]),
                ])])]],
    ];
}
