<?php
declare(strict_types=1);
namespace Enwires\Content;

use Enwires\Blocks\Registry;

/**
 * Turns a stored block {id, type, props, i18n} into the flat field array a template prints,
 * for one language. A blank or missing translation falls back to English, then to the default.
 */
final class Resolver
{
    public static function text(array $block, string $lang, array $path): string
    {
        foreach (array_unique([$lang, 'en']) as $l) {
            $v = $block['i18n'][$l] ?? [];
            foreach ($path as $p) { $v = is_array($v) ? ($v[$p] ?? null) : null; }
            if (is_string($v) && trim($v) !== '') return $v;
        }
        return '';
    }

    /** True when $lang has no own text for the path and English is shown instead. */
    public static function isFallback(array $block, string $lang, array $path): bool
    {
        if ($lang === 'en') return false;
        $v = $block['i18n'][$lang] ?? [];
        foreach ($path as $p) { $v = is_array($v) ? ($v[$p] ?? null) : null; }
        return !(is_string($v) && trim($v) !== '');
    }

    public static function fields(array $block, string $lang): array
    {
        $schema = Registry::get((string) ($block['type'] ?? ''));
        if (!$schema) return [];
        $props = is_array($block['props'] ?? null) ? $block['props'] : [];
        $out = [];
        foreach ($schema['fields'] as $f) {
            $n = $f['name'];
            switch ($f['type']) {
                case 'text': case 'textarea':
                    $out[$n] = self::text($block, $lang, [$n]); break;
                case 'select':
                    $v = (string) ($props[$n] ?? $f['default'] ?? '');
                    $out[$n] = isset($f['options'][$v]) ? $v : (string) ($f['default'] ?? array_key_first($f['options'])); break;
                case 'link':
                    $out[$n] = (string) ($props[$n] ?? $f['default'] ?? ''); break;
                case 'checkbox':
                    $out[$n] = (bool) ($props[$n] ?? $f['default'] ?? false); break;
                case 'image':
                    $out[$n] = [
                        'src' => (string) ($props[$n]['src'] ?? ''),
                        'alt' => self::text($block, $lang, [$n, 'alt']),
                        'caption' => self::text($block, $lang, [$n, 'caption']),
                    ]; break;
                case 'gallery':
                    $out[$n] = [];
                    foreach ((array) ($props[$n] ?? []) as $row) {
                        $id = (string) ($row['id'] ?? '');
                        $out[$n][] = ['id' => $id, 'src' => (string) ($row['src'] ?? ''), 'alt' => self::text($block, $lang, [$n, $id, 'alt'])];
                    } break;
                case 'repeater':
                    $out[$n] = [];
                    foreach ((array) ($props[$n] ?? []) as $row) {
                        $id = (string) ($row['id'] ?? '');
                        $item = ['id' => $id];
                        foreach ($f['sub'] as $s) $item[$s['name']] = self::text($block, $lang, [$n, $id, $s['name']]);
                        $out[$n][] = $item;
                    } break;
            }
        }
        return $out;
    }

    /** Page meta (title, description, keywords) for a language, English fallback per key. */
    public static function meta(array $doc, string $lang): array
    {
        $m = [];
        foreach (['title', 'description', 'keywords'] as $k) {
            $m[$k] = '';
            foreach (array_unique([$lang, 'en']) as $l) {
                $v = $doc['meta'][$l][$k] ?? '';
                if (is_string($v) && trim($v) !== '') { $m[$k] = trim($v); break; }
            }
        }
        return $m;
    }
}
