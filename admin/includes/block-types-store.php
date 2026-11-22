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
        foreach ($blocks as $sb) {
            if (is_array($sb) && isset($sb['type'])) {
                $out[$sb['type']][$pk] = $pages[$pk]['label'] ?? $pk;
            }
        }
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
