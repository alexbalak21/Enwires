<?php
// Admin-side storage for the page registry (content/pages.json) and the redirect
// table (content/redirects.json): create, edit, duplicate, archive, restore, delete.
// Every write makes a dated backup first and uses a locked write.

require_once __DIR__ . '/blocks-store.php';
require_once dirname(__DIR__, 2) . '/includes/redirects-core.php';
require_once dirname(__DIR__, 2) . '/includes/layout-core.php';

define('PS_MAX_PAGES', 60);
define('PS_MAX_REDIRECTS', 300);
define('PS_MAX_BACKUPS', 200);

// --- low level ----------------------------------------------------------------

function ps_backup($file, $prefix) {
    if (!is_file($file)) return;
    if (!is_dir(BACKUPS_DIR)) @mkdir(BACKUPS_DIR, 0775, true);
    @copy($file, BACKUPS_DIR . '/' . $prefix . '-' . date('Ymd-His') . '.json');
    $files = glob(BACKUPS_DIR . '/' . $prefix . '-*.json') ?: [];
    if (count($files) > PS_MAX_BACKUPS) {
        sort($files);
        foreach (array_slice($files, 0, count($files) - PS_MAX_BACKUPS) as $f) @unlink($f);
    }
}

function ps_write($file, $prefix, array $data) {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    ps_backup($file, $prefix);
    $ok = bs_write_locked($file, $json);
    return $ok;
}

/** Persist the whole page registry (key => entry as returned by enw_pages_all()). */
function ps_save_pages(array $pages) {
    $out = [];
    foreach ($pages as $key => $p) {
        $out[$key] = [
            'template' => $p['template'],
            'status'   => $p['status'],
            'slugs'    => $p['slugs'],
            'label'    => $p['label'],
            'noindex'  => !empty($p['noindex']),
            'created'  => $p['created'] ?? '',
        ];
    }
    $ok = ps_write(ENW_PAGES_FILE, 'pages', ['version' => 1, 'pages' => $out]);
    enw_pages_all(true);
    return $ok;
}

function ps_save_redirects(array $list) {
    $ok = ps_write(ENW_REDIRECTS_FILE, 'redirects', ['version' => 1, 'redirects' => array_values($list)]);
    enw_redirects_all(true);
    return $ok;
}

// --- helpers ------------------------------------------------------------------

/** The address of a page in every language: [lang => slug] (resolved, with English fallback). */
function ps_resolved_slugs($key) {
    $out = [];
    foreach (enw_page_langs() as $l) {
        $s = enw_page_slug_for($key, $l);
        if ($s !== null) $out[$l] = $s;
    }
    return $out;
}

function ps_url_path($lang, $slug) {
    return '/' . enw_lang_prefix($lang) . $slug;
}

/** Everything that points at a page: navigation, buttons, redirects. Returns a list of sentences. */
function ps_used_by($key) {
    $out = [];
    $p = enw_page_get($key);
    if (!$p) return $out;
    $site = enw_site_load();
    foreach (['nav' => 'the header menu', 'footer_nav' => 'the footer links'] as $k => $where) {
        foreach (($site[$k] ?? []) as $it) {
            if (is_array($it) && ($it['kind'] ?? 'page') === 'page' && ($it['page'] ?? '') === $key) {
                $out[] = 'A link in ' . $where;
                break;
            }
        }
    }
    $needle = $p['template'] === 'blocks' ? 'page:' . $key : $p['template'];
    $pages = enw_pages_all();
    foreach (enw_structure_load() as $pk => $blocks) {
        if (!is_array($blocks)) continue;
        $found = false;
        enw_walk_structure($blocks, function ($sb) use (&$found, $needle) {
            if ($found || !isset($sb['shared']) || !is_array($sb['shared'])) return;
            foreach ($sb['shared'] as $v) {
                if ($v === $needle) { $found = true; return; }
            }
        });
        if ($found) $out[] = 'A button in a block on "' . ($pages[$pk]['label'] ?? $pk) . '"';
    }
    $n = 0;
    foreach (enw_redirects_all() as $r) {
        if ($r['to'] === 'page:' . $key) $n++;
    }
    if ($n) $out[] = $n . ' redirect' . ($n > 1 ? 's' : '') . ' pointing to it';
    return $out;
}

/** A manual redirect that already uses this address (automatic ones are simply replaced). */
function ps_slug_redirect_problem($lang, $slug) {
    foreach (enw_redirects_all() as $r) {
        if (!$r['auto'] && $r['from'] === $slug && ($r['lang'] === '*' || $r['lang'] === $lang)) {
            return 'A redirect already uses the address "' . $slug . '". Delete that redirect first.';
        }
    }
    return null;
}

function ps_new_key_from_slug($slug) {
    $key = str_replace('-', '_', $slug);
    if (!preg_match('/^[a-z]/', $key)) $key = 'p_' . $key;
    $key = substr($key, 0, 28);
    $en = enw_lang_content('en');
    $base = $key;
    for ($i = 2; $i < 100; $i++) {
        if (enw_valid_page_key($key) && enw_page_get($key) === null && !array_key_exists($key, $en)) return $key;
        $key = $base . '_' . $i;
    }
    return null;
}

// --- create / duplicate -------------------------------------------------------

/** Give every block of a structure list (and the blocks inside its slots) a new id; $map gets old => new. */
function ps_remap_ids(array $list, array &$map) {
    $out = [];
    foreach ($list as $sb) {
        if (!is_array($sb) || !enw_valid_id($sb['id'] ?? null)) continue;
        $nid = enw_new_id('b_');
        $map[$sb['id']] = $nid;
        $sb['id'] = $nid;
        if (isset($sb['shared']) && is_array($sb['shared'])) {
            foreach ($sb['shared'] as $k => $v) {
                if (enw_is_block_list($v)) $sb['shared'][$k] = ps_remap_ids($v, $map);
            }
        }
        $out[] = $sb;
    }
    return $out;
}

/** Copy the blocks (structure + every language's texts + SEO meta) of one page into another. */
function ps_duplicate_content($from, $to) {
    $map = [];
    $newList = ps_remap_ids(enw_page_structure($from), $map);
    $targetOldIds = enw_collect_block_ids(enw_page_structure($to));   // empty for a new page
    $defaults = enw_page_defaults($from);
    foreach (enw_known_langs() as $l) {
        $data = cs_load($l);
        $blocks = (isset($data['blocks']) && is_array($data['blocks'])) ? $data['blocks'] : [];
        foreach ($map as $oldId => $newId) {
            if (isset($blocks[$oldId])) {
                $blocks[$newId] = $blocks[$oldId];
            } elseif ($defaults && isset($defaults['texts'][$l][$oldId])) {
                $blocks[$newId] = $defaults['texts'][$l][$oldId];
            }
        }
        foreach ($targetOldIds as $oid) unset($blocks[$oid]);
        $data['blocks'] = $blocks;
        if (isset($data[$from]['meta']) && is_array($data[$from]['meta'])) {
            cs_set($data, "$to.meta", $data[$from]['meta']);
        } elseif (isset($data[$to]['meta'])) {
            unset($data[$to]['meta']);
        }
        cs_save($l, $data);
    }
    $structure = enw_structure_load();
    $structure[$to] = $newList;
    return bs_structure_save($structure);
}

/** Create a page (as a draft). $copyFrom = key of a page to start from, or '' for an empty page. */
function ps_create_page($label, $slug, $copyFrom = '') {
    $label = trim((string) $label);
    $slug = strtolower(trim((string) $slug));
    if ($label === '' || mb_strlen($label) > 80) {
        return ['ok' => false, 'error' => 'Give the page a name (80 characters at most).'];
    }
    if ($slug === '') {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label))), '-');
    }
    if (count(enw_pages_all()) >= PS_MAX_PAGES) {
        return ['ok' => false, 'error' => 'Too many pages (' . PS_MAX_PAGES . ' at most).'];
    }
    if ($err = enw_slug_problem(null, 'en', $slug) ?? ps_slug_redirect_problem('en', $slug)) {
        return ['ok' => false, 'error' => $err];
    }
    if ($copyFrom !== '' && enw_page_get($copyFrom) === null) {
        return ['ok' => false, 'error' => 'The page to copy does not exist.'];
    }
    $key = ps_new_key_from_slug($slug);
    if ($key === null) {
        return ['ok' => false, 'error' => 'Could not create an internal name for this page. Try another address.'];
    }
    $pages = enw_pages_all();
    $pages[$key] = [
        'template' => 'blocks', 'status' => 'draft', 'slugs' => ['en' => $slug], 'label' => $label,
        'noindex' => true,   // hidden from search engines until the editor decides otherwise (Pages > Settings) 'url' => true, 'system' => false, 'created' => gmdate('c'),
    ];
    if ($copyFrom !== '' && !ps_duplicate_content($copyFrom, $key)) {
        return ['ok' => false, 'error' => 'Could not copy the blocks (check that content/ is writable).'];
    }
    if (!ps_save_pages($pages)) {
        return ['ok' => false, 'error' => 'Could not write content/pages.json (check that it is writable by the web server).'];
    }
    // An old redirect from this address would now be shadowed by the page: remove it.
    ps_drop_redirects_from($slug, array_keys(ps_resolved_slugs($key)));
    return ['ok' => true, 'key' => $key];
}

// --- redirects bookkeeping ------------------------------------------------------

/** Remove redirects whose address is now taken by a page. */
function ps_drop_redirects_from($slug, array $langs) {
    $list = enw_redirects_all();
    $keep = [];
    foreach ($list as $r) {
        if ($r['from'] === $slug && ($r['lang'] === '*' || in_array($r['lang'], $langs, true)) && $r['auto']) continue;
        $keep[] = $r;
    }
    if (count($keep) !== count($list)) ps_save_redirects($keep);
}

/** Add automatic 301s: oldSlugs/newSlugs are [lang => slug] maps. */
function ps_add_auto_redirects($key, array $old, array $new) {
    $changed = [];
    foreach (enw_page_langs() as $l) {
        if (isset($old[$l]) && $old[$l] !== '' && (!isset($new[$l]) || $new[$l] !== $old[$l])) {
            $changed[$l] = $old[$l];
        }
    }
    if (!$changed) return;
    $list = enw_redirects_all();
    $has = function ($from, $lang) use ($list) {
        foreach ($list as $r) if ($r['from'] === $from && $r['lang'] === $lang) return true;
        return false;
    };
    $entries = [];
    if (count($changed) === count(enw_page_langs()) && count(array_unique($changed)) === 1) {
        $entries[] = ['from' => reset($changed), 'lang' => '*'];
    } else {
        foreach ($changed as $l => $s) $entries[] = ['from' => $s, 'lang' => $l];
    }
    foreach ($entries as $e) {
        if ($has($e['from'], $e['lang'])) continue;
        $list[] = ['id' => enw_new_id('r_'), 'from' => $e['from'], 'lang' => $e['lang'], 'to' => 'page:' . $key, 'code' => 301, 'auto' => true];
    }
    ps_save_redirects($list);
}

// --- edit / archive / delete -----------------------------------------------------

/**
 * $in: label, slugs[lang], status ('published'|'draft'), noindex.
 * Changing an address keeps the old one working (automatic 301).
 */
function ps_update_page($key, array $in) {
    $pages = enw_pages_all();
    if (!isset($pages[$key]) || $pages[$key]['status'] === 'archived') {
        return ['ok' => false, 'error' => 'Unknown page.'];
    }
    $p = $pages[$key];
    $oldSlugs = ps_resolved_slugs($key);

    $label = trim((string) ($in['label'] ?? ''));
    if ($label === '' || mb_strlen($label) > 80) {
        return ['ok' => false, 'error' => 'Give the page a name (80 characters at most).'];
    }
    $p['label'] = $label;
    $p['noindex'] = !empty($in['noindex']);

    if (!$p['system']) {
        $st = $in['status'] ?? $p['status'];
        $p['status'] = in_array($st, ['published', 'draft'], true) ? $st : $p['status'];
    }

    if ($p['url'] && $key !== 'home') {
        $slugs = [];
        foreach (enw_page_langs() as $l) {
            $v = strtolower(trim((string) ($in['slugs'][$l] ?? '')));
            if ($l !== 'en' && $v === '') continue;          // empty = same address as English
            if ($err = enw_slug_problem($key, $l, $v) ?? (($v !== ($oldSlugs[$l] ?? null)) ? ps_slug_redirect_problem($l, $v) : null)) {
                return ['ok' => false, 'error' => strtoupper($l) . ': ' . $err];
            }
            $slugs[$l] = $v;
        }
        // Two languages of the SAME page may share a slug, but a slug used by this page in
        // one language must not collide with another page's resolved slug: checked above.
        $p['slugs'] = $slugs;
    }

    $pages[$key] = $p;
    if (!ps_save_pages($pages)) {
        return ['ok' => false, 'error' => 'Could not write content/pages.json (check that it is writable by the web server).'];
    }
    $new = ps_resolved_slugs($key);
    if ($p['status'] !== 'archived') {
        ps_add_auto_redirects($key, $oldSlugs, $new);
        foreach ($new as $l => $s) ps_drop_redirects_from($s, [$l]);
    }
    return ['ok' => true];
}

/** Hide a page. $redirectTo = key of a page to send its old address to ('' = none, the address becomes a 404). */
function ps_archive_page($key, $redirectTo = '') {
    $pages = enw_pages_all();
    if (!isset($pages[$key]) || $pages[$key]['system'] || $pages[$key]['status'] === 'archived') {
        return ['ok' => false, 'error' => 'This page cannot be archived.'];
    }
    if ($redirectTo !== '' && ($redirectTo === $key || !isset($pages[$redirectTo]) || !$pages[$redirectTo]['url'] || $pages[$redirectTo]['status'] === 'archived')) {
        return ['ok' => false, 'error' => 'Choose another page for the redirect.'];
    }
    $old = ps_resolved_slugs($key);
    $pages[$key]['status'] = 'archived';
    // Redirects that pointed at this page now point at the replacement (or are dropped).
    $list = [];
    foreach (enw_redirects_all() as $r) {
        if ($r['to'] === 'page:' . $key) {
            if ($redirectTo === '') continue;
            $r['to'] = 'page:' . $redirectTo;
        }
        $list[] = $r;
    }
    if (!ps_save_pages($pages)) {
        return ['ok' => false, 'error' => 'Could not write content/pages.json.'];
    }
    ps_save_redirects($list);
    if ($redirectTo !== '') {
        ps_add_auto_redirects($redirectTo, $old, []);   // (adds from=old -> page:redirectTo)
    }
    return ['ok' => true];
}

function ps_restore_page($key) {
    $pages = enw_pages_all();
    if (!isset($pages[$key]) || $pages[$key]['status'] !== 'archived') {
        return ['ok' => false, 'error' => 'This page is not archived.'];
    }
    foreach (ps_resolved_slugs($key) as $l => $s) {
        if ($err = enw_slug_problem($key, $l, $s)) {
            return ['ok' => false, 'error' => strtoupper($l) . ': ' . $err . ' Change the address of the other page first.'];
        }
    }
    $pages[$key]['status'] = 'draft';
    if (!ps_save_pages($pages)) {
        return ['ok' => false, 'error' => 'Could not write content/pages.json.'];
    }
    foreach (ps_resolved_slugs($key) as $l => $s) ps_drop_redirects_from($s, [$l]);
    return ['ok' => true];
}

/** Permanently delete an ARCHIVED page with its blocks and texts. */
function ps_delete_page($key) {
    $pages = enw_pages_all();
    if (!isset($pages[$key]) || $pages[$key]['system'] || $pages[$key]['status'] !== 'archived') {
        return ['ok' => false, 'error' => 'Only archived pages can be deleted.'];
    }
    $ids = enw_collect_block_ids(enw_page_structure($key));
    foreach (enw_known_langs() as $l) {
        $data = cs_load($l);
        foreach ($ids as $id) unset($data['blocks'][$id]);
        unset($data[$key]);
        cs_save($l, $data);
    }
    $structure = enw_structure_load();
    unset($structure[$key]);
    bs_structure_save($structure);

    $list = array_values(array_filter(enw_redirects_all(), fn($r) => $r['to'] !== 'page:' . $key));
    ps_save_redirects($list);

    unset($pages[$key]);
    if (!ps_save_pages($pages)) {
        return ['ok' => false, 'error' => 'Could not write content/pages.json.'];
    }
    return ['ok' => true];
}

// --- redirects CRUD ----------------------------------------------------------------

/** Follow a destination through the table; true when it comes back to $from (a loop). */
function ps_redirect_loops($from, $lang, $to, array $list) {
    $seen = 0;
    $target = $to;
    while ($seen++ < 8) {
        if (strpos($target, 'page:') === 0 || $target === '' || $target[0] !== '/') return false;
        $path = trim($target, '/');
        $l = '*';
        if (preg_match('#^(' . implode('|', array_diff(enw_page_langs(), ['en'])) . ')(?:/(.*))?$#', $path, $m)) {
            $l = $m[1];
            $path = $m[2] ?? '';
        }
        $path = strtolower($path);
        if ($path === $from && ($l === '*' || $lang === '*' || $l === $lang)) return true;
        $next = null;
        foreach ($list as $r) {
            if ($r['from'] === $path && ($r['lang'] === '*' || $l === '*' || $r['lang'] === $l)) { $next = $r['to']; break; }
        }
        if ($next === null) return false;
        $target = $next;
    }
    return true;
}

function ps_redirect_validate($from, $lang, $to, $ignoreId = '') {
    $from = enw_redirect_clean_from($from);
    if ($from === '' || strlen($from) > 120 || !preg_match('#^[a-z0-9_\-/]+$#', $from)) {
        return ['ok' => false, 'error' => 'The old address must be a path such as "old-offer" (letters, digits, dashes, slashes).'];
    }
    if ($lang !== '*' && !in_array($lang, enw_page_langs(), true)) $lang = '*';
    foreach (($lang === '*' ? enw_page_langs() : [$lang]) as $l) {
        $k = enw_page_find($l, $from, true);
        if ($k !== null) {
            return ['ok' => false, 'error' => 'A page (' . enw_page_get($k)['label'] . ') already lives at "' . $from . '" in ' . strtoupper($l) . '. A redirect from a live page would never run.'];
        }
    }
    if (!enw_redirect_target_ok($to)) {
        return ['ok' => false, 'error' => 'The destination must be a page of the site, a path starting with "/", or an https:// address.'];
    }
    $list = array_values(array_filter(enw_redirects_all(), fn($r) => $r['id'] !== $ignoreId));
    foreach ($list as $r) {
        if ($r['from'] === $from && ($r['lang'] === $lang || $r['lang'] === '*' || $lang === '*')) {
            return ['ok' => false, 'error' => 'There is already a redirect from this address' . ($r['lang'] === '*' ? '' : ' in ' . strtoupper($r['lang'])) . '.'];
        }
    }
    if (ps_redirect_loops($from, $lang, $to, $list)) {
        return ['ok' => false, 'error' => 'This redirect would loop back to itself.'];
    }
    return ['ok' => true, 'from' => $from, 'lang' => $lang, 'list' => $list];
}

function ps_redirect_add($from, $lang, $to, $code) {
    if (count(enw_redirects_all()) >= PS_MAX_REDIRECTS) {
        return ['ok' => false, 'error' => 'Too many redirects (' . PS_MAX_REDIRECTS . ' at most).'];
    }
    $v = ps_redirect_validate($from, $lang, $to);
    if (!$v['ok']) return $v;
    $list = $v['list'];
    $list[] = ['id' => enw_new_id('r_'), 'from' => $v['from'], 'lang' => $v['lang'], 'to' => $to, 'code' => ((int) $code) === 302 ? 302 : 301, 'auto' => false];
    return ps_save_redirects($list) ? ['ok' => true] : ['ok' => false, 'error' => 'Could not write content/redirects.json.'];
}

function ps_redirect_delete($id) {
    $list = array_values(array_filter(enw_redirects_all(), fn($r) => $r['id'] !== $id));
    return ps_save_redirects($list);
}


/**
 * Go live: replace the content of $target (blocks, texts of every language, search-engine texts) with a copy
 * of $source's. The address, name and settings of $target stay. The state it replaces is kept in its history,
 * so this can be undone from History. Optionally archive $source and send its address to $target.
 */
function ps_replace_content($target, $source, $archiveSource = false) {
    $pages = enw_pages_all();
    $blocks = enw_block_pages();
    if ($target === $source || !isset($blocks[$target]) || !isset($blocks[$source]) || $target === 'library' || $source === 'library') {
        return ['ok' => false, 'error' => 'Choose two different pages.'];
    }
    if ($archiveSource && !empty($pages[$source]['system'])) {
        return ['ok' => false, 'error' => 'A built-in page cannot be archived: untick that option.'];
    }
    hs_ensure_baseline($target);
    hs_save_version($target, 'Before replacing the content with "' . ($pages[$source]['label'] ?? $source) . '"');
    if (!ps_duplicate_content($source, $target)) {
        return ['ok' => false, 'error' => 'Could not copy the blocks (check that content/ is writable).'];
    }
    hs_save_version($target, 'Content replaced with a copy of "' . ($pages[$source]['label'] ?? $source) . '"');
    if ($archiveSource) {
        $r = ps_archive_page($source, $target);
        if (!$r['ok']) return ['ok' => true, 'warning' => 'Content replaced, but the old page could not be archived: ' . $r['error']];
    }
    return ['ok' => true];
}
