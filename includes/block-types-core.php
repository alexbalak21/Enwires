<?php
// Custom block types: content/block-types.json
//
//   { "version": 1, "types": {
//       "values_grid": { "label": "Values grid", "description": "...", "preset": "columns",
//                        "parts": ["text"], "labels": {"heading": "Our values"},
//                        "options": {"columns": "3", "card_style": "bordered", "bg": "charcoal"} } } }
//
// A custom type is a PRESET (layout, see block-presets.php) + the optional parts that are
// switched on + default values for the layout options + renamed field labels.
// enw_block_types() (block-registry.php) merges these with the built-in types.

require_once __DIR__ . '/block-presets.php';
require_once __DIR__ . '/block-design.php';

define('ENW_BLOCK_TYPES_FILE', (defined('ENW_CONTENT_DIR') ? ENW_CONTENT_DIR : dirname(__DIR__) . '/content') . '/block-types.json');

function enw_valid_block_type_key($key) {
    return is_string($key) && preg_match('/^[a-z][a-z0-9_]{1,30}$/', $key) === 1;
}

/** Stored custom types, cleaned: key => [label, description, preset, parts[], labels[], options[]]. */
function enw_block_types_custom($fresh = false) {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $out = [];
    if (is_file(ENW_BLOCK_TYPES_FILE)) {
        $data = json_decode((string) file_get_contents(ENW_BLOCK_TYPES_FILE), true);
        $presets = enw_block_presets();
        if (is_array($data) && isset($data['types']) && is_array($data['types'])) {
            foreach ($data['types'] as $key => $t) {
                if (!enw_valid_block_type_key($key) || !is_array($t)) continue;
                if (($t['preset'] ?? '') === 'design') {      // a designed block: element tree + name
                    $names = [];
                    $count = 0;
                    $out[$key] = [
                        'label'       => (isset($t['label']) && is_string($t['label']) && trim($t['label']) !== '') ? mb_substr(trim($t['label']), 0, 60) : $key,
                        'description' => is_string($t['description'] ?? null) ? mb_substr(trim($t['description']), 0, 200) : '',
                        'preset'      => 'design',
                        'design'      => enw_design_clean(is_array($t['design'] ?? null) ? $t['design'] : [], $names, $count),
                        'parts' => [], 'labels' => [], 'options' => [],
                    ];
                    continue;
                }
                if (!isset($presets[$t['preset'] ?? ''])) continue;
                $pr = $presets[$t['preset']];
                $parts = [];
                foreach ((array) ($t['parts'] ?? []) as $part) {
                    if (is_string($part) && isset($pr['parts'][$part])) $parts[] = $part;
                }
                $labels = [];
                foreach ((array) ($t['labels'] ?? []) as $fname => $lab) {
                    if (is_string($fname) && is_string($lab) && trim($lab) !== '') $labels[$fname] = mb_substr(trim($lab), 0, 80);
                }
                $options = [];
                foreach ($pr['options'] as $opt) {
                    $v = $t['options'][$opt['name']] ?? $opt['default'];
                    $options[$opt['name']] = (is_string($v) && isset($opt['options'][$v])) ? $v : $opt['default'];
                }
                $out[$key] = [
                    'label'       => (isset($t['label']) && is_string($t['label']) && trim($t['label']) !== '') ? mb_substr(trim($t['label']), 0, 60) : $key,
                    'description' => is_string($t['description'] ?? null) ? mb_substr(trim($t['description']), 0, 200) : '',
                    'preset'      => $t['preset'],
                    'parts'       => $parts,
                    'labels'      => $labels,
                    'options'     => $options,
                ];
            }
        }
    }
    $cache = $out;
    return $out;
}

/** The registry-format definition of one custom type (fields in the same format as the built-in types). */
function enw_block_type_build($t) {
    if ($t['preset'] === 'design') {
        return [
            'label'       => $t['label'],
            'description' => $t['description'] !== '' ? $t['description'] : 'A block designed in the block designer.',
            'summary'     => enw_design_summary($t['design']),
            'fields'      => enw_design_fields($t['design']),
            'custom'      => true,
            'preset'      => 'design',
            'design'      => $t['design'],
        ];
    }
    $pr = enw_block_presets()[$t['preset']];
    $hidden = [];
    foreach ($pr['parts'] as $id => $part) {
        if (!in_array($id, $t['parts'], true)) {
            foreach ($part['fields'] as $f) $hidden[$f] = true;
        }
    }
    $fields = [];
    foreach ($pr['fields'] as $fd) {
        if (isset($hidden[$fd['name']])) continue;
        if (isset($t['labels'][$fd['name']])) $fd['label'] = $t['labels'][$fd['name']];
        $fields[] = $fd;
    }
    foreach ($pr['options'] as $opt) {
        $opt['default'] = $t['options'][$opt['name']];
        $fields[] = $opt;
    }
    return [
        'label'       => $t['label'],
        'description' => $t['description'] !== '' ? $t['description'] : $pr['description'],
        'summary'     => 'heading',
        'fields'      => $fields,
        'custom'      => true,
        'preset'      => $t['preset'],
    ];
}
