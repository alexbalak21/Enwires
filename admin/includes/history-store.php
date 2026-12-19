<?php
// Page history: a snapshot of a whole page (structure + the texts and SEO meta of every language) is
// kept at each save, with date, author and a short note. Stored in data/versions/<page>/<id>.json.
//
//   hs_ensure_baseline($page)   before the first tracked change, keep the current state as the starting point
//   hs_save_version($page, $note)   after a change (nothing is stored if nothing changed)
//   hs_list($page)              newest first, with a summary of what changed since the previous version
//   hs_restore($page, $id)      put a version back; the state it replaces is kept as a version first, so a
//                               restore can itself be undone
//
// Images and videos are files, not versioned: a restored page keeps pointing at the same file names.
// Retention (admin/settings.php): versions older than N days are deleted, and at most M are kept per page;
// the 10 most recent are always kept.

require_once __DIR__ . '/blocks-store.php';

define('HS_DIR', dirname(__DIR__, 2) . '/data/versions');
define('HS_SETTINGS', dirname(__DIR__, 2) . '/data/history-settings.json');

function hs_settings() {
    $d = is_file(HS_SETTINGS) ? json_decode((string) @file_get_contents(HS_SETTINGS), true) : null;
    $d = is_array($d) ? $d : [];
    return [
        'days' => max(7, min(3650, (int) ($d['days'] ?? 365))),
        'max'  => max(10, min(1000, (int) ($d['max'] ?? 200))),
    ];
}

function hs_settings_save($days, $max) {
    @mkdir(dirname(HS_SETTINGS), 0775, true);
    return @file_put_contents(HS_SETTINGS, json_encode(['days' => (int) $days, 'max' => (int) $max]) . "\n", LOCK_EX) !== false;
}

function hs_page_dir($page) {
    return HS_DIR . '/' . preg_replace('/[^a-z0-9_]/', '', (string) $page);
}

/** The current state of a page, all languages. */
function hs_snapshot($page) {
    $structure = enw_page_structure($page);
    $ids = enw_collect_block_ids($structure);
    $defaults = enw_page_defaults($page);
    $langs = [];
    foreach (enw_known_langs() as $l) {
        $data = cs_load($l);
        $texts = [];
        foreach ($ids as $id) {
            if (isset($data['blocks'][$id]) && is_array($data['blocks'][$id])) $texts[$id] = $data['blocks'][$id];
            elseif ($defaults && isset($defaults['texts'][$l][$id])) $texts[$id] = $defaults['texts'][$l][$id];
        }
        $meta = (isset($data[$page]['meta']) && is_array($data[$page]['meta'])) ? $data[$page]['meta'] : [];
        $langs[$l] = ['texts' => $texts, 'meta' => $meta];
    }
    return ['structure' => $structure, 'langs' => $langs];
}

function hs_hash(array $snap) {
    return md5(json_encode([$snap['structure'], $snap['langs']], JSON_UNESCAPED_UNICODE));
}

function hs_files($page) {
    $f = glob(hs_page_dir($page) . '/*.json') ?: [];
    rsort($f);          // names start with the date and microseconds: newest first
    return $f;
}

function hs_read($file) {
    $d = json_decode((string) @file_get_contents($file), true);
    return is_array($d) ? $d : null;
}

/** Store the current state as a version, unless it equals the latest one. Returns the id or null. */
function hs_save_version($page, $note = '') {
    $snap = hs_snapshot($page);
    $hash = hs_hash($snap);
    $files = hs_files($page);
    if ($files) {
        $last = hs_read($files[0]);
        if ($last && ($last['hash'] ?? '') === $hash) return null;
    }
    $dir = hs_page_dir($page);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return null;
    $us = (int) ((microtime(true) - floor(microtime(true))) * 1000000);
    $id = date('Ymd-His') . '-' . sprintf('%06d', $us) . '-' . bin2hex(random_bytes(2));   // sorts by time, even for saves within one second
    $rec = ['id' => $id, 'page' => $page, 'time' => date('c'), 'user' => (string) (admin_current_user() ?? ''), 'note' => (string) $note, 'hash' => $hash] + $snap;
    if (@file_put_contents($dir . '/' . $id . '.json', json_encode($rec, JSON_UNESCAPED_UNICODE)) === false) return null;
    hs_prune($page);
    return $id;
}

function hs_ensure_baseline($page) {
    if (!hs_files($page)) hs_save_version($page, 'State before the first tracked change');
}

function hs_prune($page) {
    $s = hs_settings();
    $files = hs_files($page);
    $limit = time() - $s['days'] * 86400;
    foreach ($files as $i => $f) {
        if ($i < 10) continue;                                       // always keep the newest ten
        if ($i >= $s['max'] || (int) @filemtime($f) < $limit) @unlink($f);
    }
}

/** What changed between two snapshots (null $old = the first version). */
function hs_diff(array $new, $old) {
    if (!$old) return ['added' => 0, 'removed' => 0, 'changed' => 0, 'langs' => [], 'meta' => false, 'text' => 'First version'];
    $a = array_flip(enw_collect_block_ids($old['structure']));
    $b = array_flip(enw_collect_block_ids($new['structure']));
    $added = count(array_diff_key($b, $a));
    $removed = count(array_diff_key($a, $b));
    $byId = function (array $list) { $m = []; enw_walk_structure($list, function ($sb) use (&$m) { $m[$sb['id']] = json_encode($sb['shared'] ?? []); }); return $m; };
    $oldS = $byId($old['structure']); $newS = $byId($new['structure']);
    $changedIds = [];
    foreach ($newS as $id => $j) if (isset($oldS[$id]) && $oldS[$id] !== $j) $changedIds[$id] = true;
    $langs = [];
    $meta = false;
    foreach (enw_known_langs() as $l) {
        $ot = $old['langs'][$l]['texts'] ?? []; $nt = $new['langs'][$l]['texts'] ?? [];
        foreach ($nt as $id => $t) {
            if (isset($b[$id]) && isset($a[$id]) && json_encode($t) !== json_encode($ot[$id] ?? null)) { $changedIds[$id] = true; $langs[$l] = true; }
        }
        if (json_encode($new['langs'][$l]['meta'] ?? []) !== json_encode($old['langs'][$l]['meta'] ?? [])) { $meta = true; $langs[$l] = true; }
    }
    $changed = count($changedIds);
    $bits = [];
    if ($added) $bits[] = $added . ' block' . ($added > 1 ? 's' : '') . ' added';
    if ($removed) $bits[] = $removed . ' removed';
    if ($changed) $bits[] = $changed . ' edited';
    if ($meta) $bits[] = 'search-engine texts';
    $text = $bits ? implode(', ', $bits) : 'No visible change';
    if ($langs) $text .= ' (' . implode(', ', array_map('strtoupper', array_keys($langs))) . ')';
    return ['added' => $added, 'removed' => $removed, 'changed' => $changed, 'langs' => array_keys($langs), 'meta' => $meta, 'text' => $text];
}

/** [{id, time, user, note, summary}] newest first. */
function hs_list($page) {
    $files = hs_files($page);
    $out = [];
    foreach ($files as $i => $f) {
        $r = hs_read($f);
        if (!$r) continue;
        $prev = isset($files[$i + 1]) ? hs_read($files[$i + 1]) : null;
        $out[] = ['id' => $r['id'], 'time' => $r['time'], 'user' => $r['user'] ?? '', 'note' => $r['note'] ?? '',
                  'summary' => hs_diff($r, $prev)['text'], 'blocks' => count(enw_collect_block_ids($r['structure']))];
    }
    return $out;
}

function hs_load($page, $id) {
    if (!preg_match('/^[0-9]{8}-[0-9]{6}(-[0-9]{6})?-[a-f0-9]{4}$/', (string) $id)) return null;
    $f = hs_page_dir($page) . '/' . $id . '.json';
    return is_file($f) ? hs_read($f) : null;
}

/** Put a version back (all languages). The state it replaces is saved as a version first. */
function hs_restore($page, $id) {
    $snap = hs_load($page, $id);
    if (!$snap || !isset(enw_block_pages()[$page])) return ['ok' => false, 'error' => 'Unknown version.'];
    hs_save_version($page, 'Before restoring the version of ' . date('Y-m-d H:i', strtotime($snap['time'])));

    $oldIds = enw_collect_block_ids(enw_page_structure($page));
    $newIds = enw_collect_block_ids($snap['structure']);
    foreach (enw_known_langs() as $l) {
        $data = cs_load($l);
        foreach ($oldIds as $oid) unset($data['blocks'][$oid]);
        foreach ($newIds as $nid) {
            if (isset($snap['langs'][$l]['texts'][$nid])) $data['blocks'][$nid] = $snap['langs'][$l]['texts'][$nid];
        }
        $meta = $snap['langs'][$l]['meta'] ?? [];
        if ($meta) cs_set($data, "$page.meta", $meta); else unset($data[$page]['meta']);
        if (!cs_save($l, $data)) return ['ok' => false, 'error' => 'Could not write content/' . $l . '.json.'];
    }
    $structure = enw_structure_load();
    $structure[$page] = $snap['structure'];
    if (!bs_structure_save($structure)) return ['ok' => false, 'error' => 'Could not write content/structure.json.'];
    hs_save_version($page, 'Restored the version of ' . date('Y-m-d H:i', strtotime($snap['time'])));
    return ['ok' => true];
}

/** Blocks of a snapshot, resolved for one language, ready for the preview. */
function hs_preview_blocks(array $snap, $lang) {
    $resolve = function ($l) use ($snap) {
        $texts = $snap['langs'][$l]['texts'] ?? [];
        $out = [];
        foreach ($snap['structure'] as $sb) {
            $rb = enw_resolve_block($sb, $texts[$sb['id']] ?? [], $texts);
            if ($rb) $out[] = $rb;
        }
        return $out;
    };
    return enw_apply_fallback($resolve($lang), $resolve('en'), $lang);
}
