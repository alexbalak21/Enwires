<?php
declare(strict_types=1);
namespace Enwires;

/** The `languages` table drives every language list, URL prefix and hreflang tag. */
final class Languages
{
    private static ?array $cache = null;
    public static function reset(): void { self::$cache = null; }

    /** All languages keyed by code, ordered by position. */
    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Db::all('SELECT * FROM languages ORDER BY position, code') as $r) {
                $r['enabled'] = (bool) $r['enabled']; $r['justify'] = (bool) $r['justify'];
                self::$cache[$r['code']] = $r;
            }
        }
        return self::$cache;
    }
    public static function enabled(): array { return array_filter(self::all(), fn($l) => $l['enabled']); }
    public static function codes(): array { return array_keys(self::enabled()); }
    public static function get(string $code): ?array { return self::enabled()[$code] ?? null; }
    public static function prefix(string $code): string { return self::all()[$code]['prefix'] ?? ''; }
    /** Language code for a URL prefix such as "fr" (enabled only), or null. */
    public static function byPrefix(string $prefix): ?string
    {
        foreach (self::enabled() as $c => $l) if ($l['prefix'] !== '' && rtrim($l['prefix'], '/') === $prefix) return $c;
        return null;
    }

    public static function seed(): void
    {
        $rows = [
            ['en', 'English',  'EN', '',    'en',      'en_US', 1, 1, 0],
            ['fr', 'Français', 'FR', 'fr/', 'fr',      'fr_FR', 1, 2, 0],
            ['zh', '中文',      '中文', 'zh/', 'zh-Hans', 'zh_CN', 1, 3, 1],
            ['ja', '日本語',    'JA', 'ja/', 'ja',      'ja_JP', 1, 4, 1],
            ['ko', '한국어',    'KO', 'ko/', 'ko',      'ko_KR', 0, 5, 1],
        ];
        foreach ($rows as $r) {
            Db::run('INSERT OR IGNORE INTO languages (code,name,label,prefix,html_lang,og_locale,enabled,position,justify) VALUES (?,?,?,?,?,?,?,?,?)', $r);
        }
        self::reset();
    }
}
