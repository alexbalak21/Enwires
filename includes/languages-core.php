<?php
// Languages. The site knows a fixed list of languages (below); which ones are ENABLED, their order
// and whether text is justified are chosen in admin/settings.php and stored in content/languages.json:
//
//   { "version": 1, "enabled": {"fr": true, "ko": false}, "order": ["en","fr","zh","ja","ko"], "justify": {"ko": true} }
//
// English is always on and always the first language (it is the fallback for missing translations).
// A disabled language keeps its content, it just is not served, listed or offered.
//
// To add a language to the list: add a line to enw_known_languages(), add its 404 / send-error texts in
// includes/blocks-core.php (optional: English is the fallback) and translate it in the admin.

if (!defined('ENW_CONTENT_DIR')) {
    define('ENW_CONTENT_DIR', dirname(__DIR__) . '/content');
}
define('ENW_LANGUAGES_FILE', ENW_CONTENT_DIR . '/languages.json');

/**
 * code => label (switcher text), name (native name), prefix (URL folder), html_lang (BCP 47 tag),
 * og_locale (Open Graph), default (enabled until the admin decides otherwise).
 */
function enw_known_languages() {
    return [
        'en' => ['label' => 'EN',   'name' => 'English',  'prefix' => '',    'html_lang' => 'en',      'og_locale' => 'en_US', 'default' => true],
        'fr' => ['label' => 'FR',   'name' => 'Français', 'prefix' => 'fr/', 'html_lang' => 'fr',      'og_locale' => 'fr_FR', 'default' => true],
        'zh' => ['label' => '中文', 'name' => '中文',     'prefix' => 'zh/', 'html_lang' => 'zh-Hans', 'og_locale' => 'zh_CN', 'default' => true],
        'ja' => ['label' => 'JA',   'name' => '日本語',   'prefix' => 'ja/', 'html_lang' => 'ja',      'og_locale' => 'ja_JP', 'default' => true],
        'ko' => ['label' => '한국어', 'name' => '한국어',  'prefix' => 'ko/', 'html_lang' => 'ko',      'og_locale' => 'ko_KR', 'default' => false],
    ];
}

/** Every language code the site knows, enabled or not (storage and admin editing use this). */
function enw_known_langs() {
    return array_keys(enw_known_languages());
}

function enw_language_settings($fresh = false) {
    static $s = null;
    if ($s !== null && !$fresh) return $s;
    $known = enw_known_languages();
    $d = is_file(ENW_LANGUAGES_FILE) ? json_decode((string) @file_get_contents(ENW_LANGUAGES_FILE), true) : null;
    $d = is_array($d) ? $d : [];
    $enabled = [];
    foreach ($known as $code => $meta) {
        $enabled[$code] = $code === 'en' ? true : (isset($d['enabled'][$code]) ? (bool) $d['enabled'][$code] : $meta['default']);
    }
    $order = [];
    foreach ((array) ($d['order'] ?? []) as $c) {
        if (isset($known[$c]) && $c !== 'en' && !in_array($c, $order, true)) $order[] = $c;
    }
    foreach ($known as $c => $m) {
        if ($c !== 'en' && !in_array($c, $order, true)) $order[] = $c;
    }
    array_unshift($order, 'en');
    $justify = [];
    foreach ($known as $c => $m) $justify[$c] = !empty($d['justify'][$c]);
    return $s = ['enabled' => $enabled, 'order' => $order, 'justify' => $justify];
}

/** Enabled language codes, in display order ('en' first). */
function enw_enabled_langs() {
    $s = enw_language_settings();
    return array_values(array_filter($s['order'], fn($c) => $s['enabled'][$c]));
}

/** code => native name of the enabled languages (for the admin's language buttons). */
function enw_admin_languages() {
    $known = enw_known_languages();
    $out = [];
    foreach (enw_enabled_langs() as $c) $out[$c] = $known[$c]['name'];
    return $out;
}

function enw_language_justify($code) {
    return !empty(enw_language_settings()['justify'][$code]);
}

function enw_valid_lang($code) {
    return is_string($code) && isset(enw_known_languages()[$code]);
}

/** Save: $enabled = [code => bool], $order = [codes], $justify = [code => bool]. */
function enw_language_settings_save(array $enabled, array $order, array $justify) {
    $out = ['version' => 1, 'enabled' => [], 'order' => [], 'justify' => []];
    foreach (enw_known_languages() as $c => $m) {
        $out['enabled'][$c] = $c === 'en' ? true : !empty($enabled[$c]);
        $out['justify'][$c] = !empty($justify[$c]);
    }
    foreach ($order as $c) {
        if (enw_valid_lang($c) && !in_array($c, $out['order'], true)) $out['order'][] = $c;
    }
    $json = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    if (@file_put_contents(ENW_LANGUAGES_FILE, $json, LOCK_EX) === false) return false;
    enw_language_settings(true);
    return true;
}
