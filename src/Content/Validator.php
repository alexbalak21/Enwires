<?php
declare(strict_types=1);
namespace Enwires\Content;

use Enwires\Blocks\Registry;
use Enwires\Html\Sanitizer;
use Enwires\Languages;

/**
 * Validates and normalises a page document before it is stored. Unknown block types, unknown
 * fields and bad values are rejected or dropped; rich text is sanitized on the way in.
 * Returns [normalisedDocument, errors[]].
 */
final class Validator
{
    private const MAX_TEXT = 20000;
    private const MAX_BLOCKS = 200;
    private const IMG = '/^[A-Za-z0-9][A-Za-z0-9_.\/-]{0,200}$/';

    public static function normalise(array $doc): array
    {
        $errors = [];
        $langs = array_keys(Languages::all());
        $out = ['schema' => 1, 'meta' => [], 'blocks' => []];

        foreach ((array) ($doc['meta'] ?? []) as $l => $m) {
            if (!in_array($l, $langs, true) || !is_array($m)) continue;
            foreach (['title' => 200, 'description' => 400, 'keywords' => 400] as $k => $max) {
                $v = trim((string) ($m[$k] ?? ''));
                if (mb_strlen($v) > $max) { $errors[] = "meta.$l.$k is too long (max $max)."; $v = mb_substr($v, 0, $max); }
                $out['meta'][$l][$k] = $v;
            }
        }

        $blocks = (array) ($doc['blocks'] ?? []);
        if (count($blocks) > self::MAX_BLOCKS) { $errors[] = 'Too many blocks.'; $blocks = array_slice($blocks, 0, self::MAX_BLOCKS); }
        $seen = [];
        foreach ($blocks as $i => $b) {
            if (!is_array($b)) { $errors[] = "Block #$i is not an object."; continue; }
            $type = (string) ($b['type'] ?? '');
            $schema = Registry::get($type);
            if (!$schema) { $errors[] = "Block #$i has an unknown type."; continue; }
            $id = (string) ($b['id'] ?? '');
            if (!preg_match('/^[a-z0-9_-]{1,40}$/i', $id) || isset($seen[$id])) $id = 'b_' . bin2hex(random_bytes(4));
            $seen[$id] = true;
            $out['blocks'][] = ['id' => $id, 'type' => $type, 'props' => self::props($schema, (array) ($b['props'] ?? []), $errors, $i), 'i18n' => self::i18n($schema, (array) ($b['i18n'] ?? []), $langs, $errors, $i)];
        }
        return [$out, $errors];
    }

    private static function props(array $schema, array $in, array &$errors, int $i): array
    {
        $out = [];
        foreach ($schema['fields'] as $f) {
            $n = $f['name']; if (!array_key_exists($n, $in)) continue; $v = $in[$n];
            switch ($f['type']) {
                case 'select':
                    if (is_string($v) && isset($f['options'][$v])) $out[$n] = $v; else $errors[] = "Block #$i: invalid value for $n."; break;
                case 'checkbox': $out[$n] = (bool) $v; break;
                case 'link':
                    $v = trim((string) $v);
                    if ($v === '' || preg_match('/^page:[a-z0-9_-]{1,60}$/', $v) || (Sanitizer::safeUrl($v) && !str_starts_with($v, 'javascript'))) $out[$n] = $v;
                    else $errors[] = "Block #$i: invalid link in $n."; break;
                case 'image':
                    $src = (string) ($v['src'] ?? ''); 
                    if ($src === '' || preg_match(self::IMG, $src)) $out[$n] = ['src' => $src]; else $errors[] = "Block #$i: invalid image file name."; break;
                case 'gallery':
                    $rows = [];
                    foreach ((array) $v as $row) {
                        $src = (string) ($row['src'] ?? '');
                        if ($src !== '' && !preg_match(self::IMG, $src)) { $errors[] = "Block #$i: invalid image file name."; continue; }
                        $rows[] = ['id' => self::rowId($row), 'src' => $src];
                    }
                    $out[$n] = $rows; break;
                case 'repeater':
                    $out[$n] = array_map(fn($row) => ['id' => self::rowId($row)], array_values((array) $v)); break;
            }
        }
        return $out;
    }

    private static function rowId(mixed $row): string
    {
        $id = is_array($row) ? (string) ($row['id'] ?? '') : '';
        return preg_match('/^[a-z0-9_-]{1,20}$/i', $id) ? $id : 'r' . bin2hex(random_bytes(3));
    }

    private static function i18n(array $schema, array $in, array $langs, array &$errors, int $i): array
    {
        $out = [];
        foreach ($in as $lang => $texts) {
            if (!in_array($lang, $langs, true) || !is_array($texts)) continue;
            $clean = [];
            foreach ($schema['fields'] as $f) {
                $n = $f['name']; if (!array_key_exists($n, $texts)) continue; $v = $texts[$n];
                switch ($f['type']) {
                    case 'text': case 'textarea': $clean[$n] = self::str($v, $errors, $i); break;
                    case 'image':
                        $clean[$n] = ['alt' => self::str($v['alt'] ?? '', $errors, $i), 'caption' => self::str($v['caption'] ?? '', $errors, $i)]; break;
                    case 'gallery':
                        foreach ((array) $v as $id => $row) $clean[$n][(string) $id] = ['alt' => self::str($row['alt'] ?? '', $errors, $i)]; break;
                    case 'repeater':
                        foreach ((array) $v as $id => $row) foreach ($f['sub'] as $s) {
                            if (isset($row[$s['name']])) $clean[$n][(string) $id][$s['name']] = self::str($row[$s['name']], $errors, $i);
                        } break;
                }
            }
            if ($clean) $out[$lang] = $clean;
        }
        return $out;
    }

    private static function str(mixed $v, array &$errors, int $i): string
    {
        $v = trim((string) $v);
        if (mb_strlen($v) > self::MAX_TEXT) { $errors[] = "Block #$i: a text is too long."; $v = mb_substr($v, 0, self::MAX_TEXT); }
        return Sanitizer::inline($v) === htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ? $v : self::storeSafe($v);
    }

    /** Store text in its sanitized form, so what is saved is already safe (it is sanitized again at render). */
    private static function storeSafe(string $v): string { return Sanitizer::inline($v); }
}
