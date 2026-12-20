<?php
declare(strict_types=1);
namespace Enwires\Service;

use Enwires\Db;
use Enwires\Languages;
use Enwires\Util;

final class Redirects
{
    public static function normalise(string $path): string
    {
        $p = (string) parse_url($path, PHP_URL_PATH);
        return strtolower(trim((string) preg_replace('#/+#', '/', $p), '/'));
    }

    public static function find(string $lang, string $rest): ?array
    {
        $rest = strtolower(trim($rest, '/'));
        return Db::one("SELECT * FROM redirects WHERE lower(from_path) = ? AND (lang = ? OR lang IS NULL) ORDER BY lang IS NULL LIMIT 1", [$rest, $lang]);
    }

    /** Error message, or null when the redirect is acceptable (no loop, not a live page, not a duplicate). */
    public static function error(string $from, ?string $lang, ?string $targetKey, ?string $targetUrl, int $code): ?string
    {
        $from = self::normalise($from);
        if ($from === '') return 'The old address cannot be empty.';
        if (!in_array($code, [301, 302], true)) return 'Code must be 301 or 302.';
        if (!$targetKey === !$targetUrl) return 'Give either a page or an address as the destination.';
        if ($targetUrl !== null && !preg_match('#^(https?://|/)#', $targetUrl)) return 'The destination must start with http(s):// or /.';
        foreach ($lang ? [$lang] : Languages::codes() as $l) {
            $map = Pages::slugMap($l);
            if (isset($map[$from])) return "\"$from\" is the address of a live page in $l: a redirect would hide it.";
        }
        if ($targetKey !== null) {
            $t = Pages::get($targetKey); if (!$t) return 'Unknown destination page.';
            foreach ($lang ? [$lang] : Languages::codes() as $l) if ((Pages::slug($t, $l) ?? null) === $from) return 'This redirect would loop to itself.';
        } elseif ($targetUrl !== null && str_starts_with($targetUrl, '/') && self::normalise($targetUrl) === $from) {
            return 'This redirect would loop to itself.';
        }
        if (Db::one('SELECT id FROM redirects WHERE lower(from_path) = ? AND COALESCE(lang, "*") = ?', [$from, $lang ?? '*'])) return 'A redirect from this address already exists.';
        return null;
    }

    public static function add(string $from, ?string $lang, ?string $targetKey, ?string $targetUrl, int $code = 301, bool $auto = false): ?string
    {
        if ($e = self::error($from, $lang, $targetKey, $targetUrl, $code)) return $e;
        Db::run('INSERT INTO redirects (from_path,lang,target_page_key,target_url,code,is_auto,created_at) VALUES (?,?,?,?,?,?,?)', [self::normalise($from), $lang, $targetKey, $targetUrl, $code, (int) $auto, Util::now()]);
        return null;
    }

    /** Created when a live page's address changes. Silently skipped if it cannot be created (e.g. a loop). */
    public static function addAuto(string $oldSlug, string $lang, string $targetKey): void
    {
        Db::run('DELETE FROM redirects WHERE lower(from_path) = ? AND lang = ? AND is_auto = 1', [strtolower($oldSlug), $lang]);
        self::add($oldSlug, $lang, $targetKey, null, 301, true);
    }

    public static function delete(int $id): void { Db::run('DELETE FROM redirects WHERE id = ?', [$id]); }
    public static function all(): array { return Db::all('SELECT * FROM redirects ORDER BY id DESC'); }

    /** Destination URL (path or absolute) of a redirect row, in the visitor's language. */
    public static function target(array $r, string $lang): string
    {
        if ($r['target_page_key'] !== null) {
            $p = Pages::get($r['target_page_key']);
            return $p ? \Enwires\Render\Urls::path($r['target_page_key'], $lang) : '/';
        }
        return (string) $r['target_url'];
    }
}
