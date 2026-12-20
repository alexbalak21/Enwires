<?php
declare(strict_types=1);
namespace Enwires;

final class Settings
{
    public static function get(string $key, array $default = []): array
    {
        $r = Db::one('SELECT value FROM settings WHERE key = ?', [$key]);
        return $r ? self::mergeDefaults($default, Util::unjson($r['value'])) : $default;
    }
    /** Stored values override defaults; lists (menus) are replaced as a whole, associative arrays are merged key by key. */
    private static function mergeDefaults(array $default, array $stored): array
    {
        foreach ($stored as $k => $v) {
            $default[$k] = (is_array($v) && !array_is_list($v) && is_array($default[$k] ?? null)) ? self::mergeDefaults($default[$k], $v) : $v;
        }
        return $default;
    }
    public static function set(string $key, array $value): void
    {
        Db::run('INSERT INTO settings (key,value,updated_at) VALUES (?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value, updated_at=excluded.updated_at', [$key, Util::json($value), Util::now()]);
    }
    public static function setI18n(string $key, string $lang, array $value): void
    {
        Db::run('INSERT INTO settings_i18n (key,lang,value) VALUES (?,?,?) ON CONFLICT(key,lang) DO UPDATE SET value=excluded.value', [$key, $lang, Util::json($value)]);
    }
    /** Translated texts of a setting: the language's non-empty values, English for the rest. */
    public static function i18n(string $key, string $lang): array
    {
        $out = [];
        foreach (array_unique(['en', $lang]) as $l) {
            $r = Db::one('SELECT value FROM settings_i18n WHERE key = ? AND lang = ?', [$key, $l]);
            $out = self::mergeNonEmpty($out, $r ? Util::unjson($r['value']) : []);
        }
        return $out;
    }
    private static function mergeNonEmpty(array $base, array $over): array
    {
        foreach ($over as $k => $v) {
            if (is_array($v)) $base[$k] = self::mergeNonEmpty(is_array($base[$k] ?? null) ? $base[$k] : [], $v);
            elseif ($v !== '' && $v !== null) $base[$k] = $v;
        }
        return $base;
    }
    public static function mergeTexts(array $base, array $over): array { return self::mergeNonEmpty($base, $over); }

    /** Site-wide defaults (brand, header/footer, contact), as seeded from the live Enwires site. */
    public static function site(): array
    {
        return self::get('site', [
            'name' => 'ENWIRES',
            'logo' => 'logo.png', 'wordmark' => '',
            'nav' => ['home', 'product', 'contact'],
            'footer_nav' => ['home', 'product', 'contact'],
            'show_lang_switch' => true,
            'location' => '115 Allée Galilée, 38330 Montbonnot-Saint-Martin, France',
            'email' => 'contact@enwires.com',
            'contact_recipient' => 'contact@enwires.com',
            'badge' => 'socotec-iso9001.png',
            'default_image' => 'bottles.jpg',
            'default_description' => 'Enwires develops SiBoost, a silicon-graphite composite that increases the energy density of lithium-ion batteries.',
            'default_keywords' => 'Enwires, SiBoost, silicon graphite composite, battery anode material, lithium-ion battery',
        ]);
    }
}
