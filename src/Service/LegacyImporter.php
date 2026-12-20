<?php
declare(strict_types=1);
namespace Enwires\Service;

use Enwires\Blocks\Registry;
use Enwires\Db;
use Enwires\Languages;
use Enwires\Settings;
use Enwires\Util;

/**
 * Imports a legacy Enwires export (content/*.json, data/admin.sqlite) into the new database.
 * Repeatable on an empty database; prints a report of everything it could not map.
 */
final class LegacyImporter
{
    private const DEFAULT_PAGES = [
        'home'     => ['label' => 'Home',    'slugs' => ['en' => ''],        'url' => true,  'noindex' => false],
        'product'  => ['label' => 'Product', 'slugs' => ['en' => 'product'], 'url' => true,  'noindex' => false],
        'contact'  => ['label' => 'Contact', 'slugs' => ['en' => 'contact'], 'url' => true,  'noindex' => false],
        'notfound' => ['label' => '404 page', 'slugs' => [],                 'url' => false, 'noindex' => true],
    ];
    private const LEGACY_LINKS = ['index.php' => 'page:home', 'product.php' => 'page:product', 'contact.php' => 'page:contact', '' => ''];

    public static function run(string $dir): array
    {
        $dir = rtrim($dir, '/');
        $report = ['imported' => [], 'skipped' => [], 'warnings' => []];
        Languages::seed();

        // languages that have a content file are enabled (Korean stays off)
        $texts = [];
        foreach (array_keys(Languages::all()) as $code) {
            $f = "$dir/content/$code.json";
            if (is_file($f)) { $texts[$code] = json_decode((string) file_get_contents($f), true) ?: []; }
        }
        if (!isset($texts['en'])) throw new \RuntimeException("content/en.json not found in $dir");
        foreach (Languages::all() as $code => $l) Db::run('UPDATE languages SET enabled = ? WHERE code = ?', [(int) (isset($texts[$code]) || $code === 'en'), $code]);
        Languages::reset();

        $structure = is_file("$dir/content/structure.json") ? (json_decode((string) file_get_contents("$dir/content/structure.json"), true) ?: []) : [];
        $legacyPages = [];
        if (is_file("$dir/content/pages.json")) $legacyPages = (json_decode((string) file_get_contents("$dir/content/pages.json"), true)['pages'] ?? []);
        else $report['warnings'][] = 'content/pages.json not found: using the three built-in pages. Export it from the live server to import pages created in the admin.';
        foreach (['site.json' => 'header/footer settings', 'redirects.json' => 'redirects', 'block-types.json' => 'custom blocks'] as $f => $what) {
            if (is_file("$dir/content/$f")) $report['warnings'][] = "content/$f ($what) was found but is not imported automatically: re-enter it in the admin.";
        }

        $defs = self::DEFAULT_PAGES;
        foreach ($legacyPages as $k => $p) {
            if (isset($defs[$k]) || !preg_match('/^[a-z0-9_]{1,40}$/', (string) $k)) {
                if (isset($defs[$k])) { $defs[$k]['slugs'] = array_filter(array_merge($defs[$k]['slugs'], (array) ($p['slugs'] ?? [])), fn($s) => $s !== null); $defs[$k]['noindex'] = (bool) ($p['noindex'] ?? $defs[$k]['noindex']); }
                continue;
            }
            if (($p['status'] ?? '') === 'archived') { $report['skipped'][] = "page $k (archived)"; continue; }
            $defs[$k] = ['label' => (string) ($p['label'] ?? $k), 'slugs' => (array) ($p['slugs'] ?? []), 'url' => (bool) ($p['url'] ?? true), 'noindex' => (bool) ($p['noindex'] ?? true), 'draft' => ($p['status'] ?? '') === 'draft'];
        }
        if (isset($legacyPages['library'])) $report['skipped'][] = 'library (reusable blocks): not supported yet';

        foreach ($defs as $key => $def) {
            if (Pages::get($key)) { $report['skipped'][] = "page $key (already exists)"; continue; }
            $blocks = [];
            $src = $structure[$key] ?? null;
            if (is_array($src)) {
                foreach ($src as $b) { if ($nb = self::convertBlock($b, $texts, $report, $key)) $blocks[] = $nb; }
            } elseif ($key === 'contact') { $blocks = self::contactBlocks($texts); }
            elseif ($key === 'notfound') { $blocks = self::notFoundBlocks(); }
            else $report['warnings'][] = "page $key has no blocks in structure.json";

            $doc = ['schema' => 1, 'meta' => [], 'blocks' => $blocks];
            foreach ($texts as $lang => $t) {
                $m = $t[$key]['meta'] ?? null;
                if (is_array($m)) $doc['meta'][$lang] = ['title' => (string) ($m['title'] ?? ''), 'description' => (string) ($m['description'] ?? ''), 'keywords' => (string) ($m['keywords'] ?? '')];
            }
            $slugs = [];
            if ($def['url']) foreach ($def['slugs'] as $l => $s) if (isset(Languages::all()[$l])) $slugs[$l] = (string) $s;
            if ($def['url'] && !isset($slugs['en'])) $slugs['en'] = $key === 'home' ? '' : $key;
            $id = Pages::create($key, $def['label'], $slugs, $doc, !empty($def['draft']) ? 'draft' : 'published', in_array($key, array_keys(self::DEFAULT_PAGES), true), $def['url'], $def['noindex']);
            $report['imported'][] = "page $key: " . count($blocks) . ' blocks';
        }

        // header / footer texts from the old language files
        foreach ($texts as $lang => $t) {
            Settings::setI18n('texts', $lang, [
                'tagline' => (string) ($t['site']['tagline'] ?? ''),
                'toggle_aria' => (string) ($t['nav']['toggle_aria'] ?? ''),
                'logo_alt' => (string) ($t['nav']['logo_alt'] ?? ''),
                'nav' => ['home' => (string) ($t['nav']['home'] ?? ''), 'product' => (string) ($t['nav']['product'] ?? ''), 'contact' => (string) ($t['nav']['contact'] ?? '')],
                'badge_alt' => $lang === 'en' ? 'ISO 9001 certified - SOCOTEC' : '',
                'copyright' => '© ENWIRES — {year}',
            ]);
        }
        Settings::set('site', Settings::site());

        // admin accounts (bcrypt hashes stay valid; they are upgraded at the next login)
        $dbf = "$dir/data/admin.sqlite";
        if (is_file($dbf)) {
            try {
                $old = new \PDO('sqlite:' . $dbf);
                foreach ($old->query('SELECT username, email, password_hash FROM users') as $u) {
                    if (Db::one('SELECT id FROM users WHERE email = ?', [$u['email']])) continue;
                    Db::run('INSERT INTO users (email,name,password_hash,role,created_at) VALUES (?,?,?,?,?)', [$u['email'], $u['username'], $u['password_hash'], 'admin', Util::now()]);
                    $report['imported'][] = 'user ' . $u['email'];
                }
            } catch (\Throwable $e) { $report['warnings'][] = 'Could not read data/admin.sqlite: ' . $e->getMessage(); }
        }
        Pages::reset();
        return $report;
    }

    private static function convertBlock(array $b, array $texts, array &$report, string $page): ?array
    {
        $type = (string) ($b['type'] ?? '');
        $schema = Registry::get($type);
        if (!$schema) { $report['skipped'][] = "block {$b['id']} on $page: type \"$type\" is not supported yet"; return null; }
        $shared = is_array($b['shared'] ?? null) ? $b['shared'] : [];
        $props = [];
        foreach ($schema['fields'] as $f) {
            $n = $f['name']; if (!array_key_exists($n, $shared)) continue;
            $props[$n] = $f['type'] === 'link' ? self::link((string) $shared[$n]) : $shared[$n];
        }
        $i18n = [];
        foreach ($texts as $lang => $t) { $bt = $t['blocks'][$b['id']] ?? null; if (is_array($bt)) $i18n[$lang] = $bt; }
        return ['id' => (string) $b['id'], 'type' => $type, 'props' => $props, 'i18n' => $i18n];
    }

    public static function link(string $v): string
    {
        $v = trim($v);
        if (array_key_exists($v, self::LEGACY_LINKS)) return self::LEGACY_LINKS[$v];
        return $v;     // "page:<key>" and absolute URLs are already in the new format
    }

    private static function contactBlocks(array $texts): array
    {
        $intro = ['id' => 'contact_intro', 'type' => 'page-intro', 'props' => ['tight' => true], 'i18n' => []];
        $form = ['id' => 'contact_form', 'type' => 'contact-form', 'props' => ['bg' => 'paper', 'show_info' => true], 'i18n' => []];
        foreach ($texts as $lang => $t) {
            $c = $t['contact'] ?? []; if (!$c) continue;
            $intro['i18n'][$lang] = ['eyebrow' => (string) ($c['hero']['eyebrow'] ?? ''), 'heading' => (string) ($c['hero']['title'] ?? ''), 'text' => (string) ($c['hero']['text'] ?? '')];
            $form['i18n'][$lang] = array_merge((array) ($c['form'] ?? []), [
                'info_location_label' => (string) ($c['info']['location_label'] ?? ''), 'info_email_label' => (string) ($c['info']['email_label'] ?? '')]);
        }
        return [$intro, $form];
    }

    private static function notFoundBlocks(): array
    {
        $h = ['en' => 'Page not found', 'fr' => 'Page introuvable', 'zh' => '页面未找到', 'ja' => 'ページが見つかりません'];
        $t = ['en' => 'The page you are looking for does not exist or has moved.', 'fr' => "La page que vous cherchez n'existe pas ou a été déplacée.", 'zh' => '您查找的页面不存在或已被移动。', 'ja' => 'お探しのページは存在しないか、移動されました。'];
        $c = ['en' => 'Back to the home page', 'fr' => "Retour à l'accueil", 'zh' => '返回首页', 'ja' => 'ホームへ戻る'];
        $intro = ['id' => 'nf_intro', 'type' => 'page-intro', 'props' => ['tight' => true], 'i18n' => []];
        $cta = ['id' => 'nf_cta', 'type' => 'cta', 'props' => ['bg' => 'charcoal', 'button_link' => 'page:home'], 'i18n' => []];
        foreach ($h as $l => $x) { $intro['i18n'][$l] = ['eyebrow' => '404', 'heading' => $x, 'text' => $t[$l]]; $cta['i18n'][$l] = ['button' => $c[$l]]; }
        return [$intro, $cta];
    }
}
