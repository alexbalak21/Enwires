<?php
// Redirects: content/redirects.json
//
//   { "version": 1, "redirects": [
//       { "id": "r_ab12cd34", "from": "old-offer", "lang": "*", "to": "page:product", "code": 301, "auto": false } ] }
//
//   from  the OLD address without the language prefix and without slashes at the ends
//   lang  '*' (every language) or one language code
//   to    'page:<key>'  (that page, in the visitor's language)
//         '/some/path'  (a path on this site)
//         'https://...' (another site)
//   code  301 (permanent) or 302 (temporary)
//   auto  true = created by the admin when a page address changed / a page was archived

require_once __DIR__ . '/pages-core.php';

define('ENW_REDIRECTS_FILE', ENW_CONTENT_DIR . '/redirects.json');

function enw_redirect_clean_from($from) {
    $from = strtolower(trim((string) $from));
    $from = preg_replace('#^https?://[^/]+#', '', $from);
    $from = trim((string) preg_replace('#/+#', '/', $from), '/');
    return $from;
}

function enw_redirects_all($fresh = false) {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $out = [];
    if (is_file(ENW_REDIRECTS_FILE)) {
        $data = json_decode((string) file_get_contents(ENW_REDIRECTS_FILE), true);
        if (is_array($data) && isset($data['redirects']) && is_array($data['redirects'])) {
            foreach ($data['redirects'] as $r) {
                if (!is_array($r)) continue;
                $from = enw_redirect_clean_from($r['from'] ?? '');
                $to = (string) ($r['to'] ?? '');
                $lang = (string) ($r['lang'] ?? '*');
                if ($from === '' || $to === '') continue;
                if ($lang !== '*' && !in_array($lang, enw_known_langs(), true)) $lang = '*';
                $out[] = [
                    'id'   => (is_string($r['id'] ?? null) && preg_match('/^[a-z0-9_]{1,40}$/', $r['id'])) ? $r['id'] : 'r_' . substr(md5($from . $lang . $to), 0, 8),
                    'from' => $from,
                    'lang' => $lang,
                    'to'   => $to,
                    'code' => ((int) ($r['code'] ?? 301)) === 302 ? 302 : 301,
                    'auto' => !empty($r['auto']),
                ];
            }
        }
    }
    $cache = $out;
    return $out;
}

/** Is this a destination we accept? (internal page, site path or https URL) */
function enw_redirect_target_ok($to) {
    if (strpos($to, 'page:') === 0) {
        $p = enw_page_get(substr($to, 5));
        return $p !== null && $p['url'] && $p['status'] !== 'archived';
    }
    if ($to !== '' && $to[0] === '/' && substr($to, 0, 2) !== '//') return true;
    return (bool) preg_match('#^https://[^\s/]+\.[^\s]*$#i', $to);
}

/** Real URL for a redirect destination, in the visitor's language. */
function enw_redirect_target_url($to, $lang) {
    if (strpos($to, 'page:') === 0) {
        $slug = enw_page_slug_for(substr($to, 5), $lang);
        return '/' . enw_lang_prefix($lang) . ($slug === null ? '' : $slug);
    }
    return $to;
}

/** First redirect that answers to this path in this language, or null. */
function enw_redirect_find($lang, $rest) {
    $rest = enw_redirect_clean_from($rest);
    if ($rest === '') return null;
    foreach (enw_redirects_all() as $r) {
        if (($r['lang'] === '*' || $r['lang'] === $lang) && $r['from'] === $rest) {
            if (!enw_redirect_target_ok($r['to'])) continue;   // never send visitors to a dead target
            return $r;
        }
    }
    return null;
}
