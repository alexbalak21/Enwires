<?php
declare(strict_types=1);
namespace Enwires\Render;

use Enwires\Config;
use Enwires\Db;
use Enwires\Languages;
use Enwires\Service\Pages;
use Enwires\Settings;
use Enwires\Util;

/**
 * Compiles the published site into public/_site/ (one HTML file per page and language),
 * plus public/sitemap.xml and public/robots.txt. Everything is rebuilt on every publish:
 * no dependency tracking, so there is no stale-cache class of bug. The swap at the end is
 * all-or-nothing; during the swap the PHP fallback renders pages live.
 */
final class SiteBuilder
{
    public static function publicDir(): string { return (string) Config::get('public_dir'); }

    /** Problems that must stop a build. Empty array = fine. */
    public static function validate(): array
    {
        $errors = [];
        $pages = Pages::all();
        $live = array_filter($pages, fn($p) => Pages::isLive($p));
        if (!isset($live['home'])) $errors[] = 'The home page is not published.';
        $langs = Languages::codes();
        if (!in_array('en', $langs, true)) $errors[] = 'English must be enabled.';

        foreach ($langs as $lang) {                         // two live pages must not share an address
            $seen = [];
            foreach ($live as $k => $p) {
                if (!$p['has_url']) continue;
                $s = Pages::slug($p, $lang);
                if (isset($seen[$s])) $errors[] = "Pages \"{$seen[$s]}\" and \"$k\" share the address \"/" . Languages::prefix($lang) . "$s\".";
                $seen[$s] = $k;
            }
        }
        foreach ($live as $k => $p) {
            if ($p['has_url'] && !isset($p['slugs']['en']) && $k !== 'home') $errors[] = "Page \"$k\" has no English address.";
            $doc = Pages::document($k, 'published') ?? [];
            foreach ($doc['blocks'] ?? [] as $b) {
                foreach (self::leaves($b['props'] ?? []) as [$name, $val]) {
                    if (is_string($val) && str_starts_with($val, 'page:')) {
                        $t = $pages[substr($val, 5)] ?? null;
                        if (!$t || !Pages::isLive($t) || !$t['has_url']) $errors[] = "Page \"$k\": a link points to \"" . substr($val, 5) . "\", which is not live.";
                    }
                    if ($name === 'src' && is_string($val) && $val !== '' && !is_file(self::publicDir() . '/assets/img/' . $val)) $errors[] = "Page \"$k\": the image \"$val\" does not exist.";
                }
            }
        }
        foreach (Settings::site()['nav'] as $k) if (!isset($live[$k])) $errors[] = "The header menu links to \"$k\", which is not live.";
        return array_values(array_unique($errors));
    }

    /** Every scalar in nested props as [fieldName, value] pairs (so links and image files are found at any depth). */
    private static function leaves(array $a): array
    {
        $out = [];
        $walk = function ($v, string $name) use (&$walk, &$out): void {
            if (is_array($v)) { foreach ($v as $k => $x) $walk($x, is_string($k) ? $k : $name); return; }
            $out[] = [$name, $v];
        };
        $walk($a, '');
        return $out;
    }

    /** @return array{ok:bool, pages:int, files:int, errors:array, ms:int} */
    public static function build(): array
    {
        $t0 = microtime(true);
        $lockFile = Config::get('storage_dir') . '/build.lock';
        @mkdir(dirname($lockFile), 0770, true);
        $lock = fopen($lockFile, 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return ['ok' => false, 'pages' => 0, 'files' => 0, 'errors' => ['Another build is running. Try again in a moment.'], 'ms' => 0];
        try {
            Pages::reset(); Languages::reset();
            $errors = self::validate();
            if ($errors) return self::record($t0, false, 0, 0, $errors);

            $public = self::publicDir();
            $next = $public . '/_site.next';
            Util::rmTree($next); mkdir($next, 0775, true);
            $files = 0; $pages = 0;
            foreach (Pages::all() as $key => $p) {
                if (!Pages::isLive($p) || !$p['has_url']) continue;
                $doc = Pages::document($key, 'published');
                $pages++;
                foreach (Languages::codes() as $lang) {
                    $html = Renderer::page($key, $lang, $doc);
                    Util::writeAtomic($next . '/' . Urls::file($key, $lang), $html);
                    $files++;
                }
            }
            // swap: _site -> _site.old, _site.next -> _site, delete the old one
            $cur = $public . '/_site'; $old = $public . '/_site.old';
            Util::rmTree($old);
            if (is_dir($cur) && !rename($cur, $old)) throw new \RuntimeException('Could not move the current site aside.');
            if (!rename($next, $cur)) { if (is_dir($old)) rename($old, $cur); throw new \RuntimeException('Could not put the new site in place.'); }
            Util::rmTree($old);

            Util::writeAtomic($public . '/sitemap.xml', self::sitemap());
            Util::writeAtomic($public . '/robots.txt', self::robots());
            return self::record($t0, true, $pages, $files + 2, []);
        } catch (\Throwable $e) {
            return self::record($t0, false, 0, 0, [$e->getMessage()]);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private static function record(float $t0, bool $ok, int $pages, int $files, array $errors): array
    {
        $ms = (int) round((microtime(true) - $t0) * 1000);
        try {
            Db::run('INSERT INTO build_runs (started_at,duration_ms,pages,files,status,error) VALUES (?,?,?,?,?,?)', [Util::now(), $ms, $pages, $files, $ok ? 'ok' : 'failed', $errors ? implode("\n", $errors) : null]);
        } catch (\Throwable) {}
        return ['ok' => $ok, 'pages' => $pages, 'files' => $files, 'errors' => $errors, 'ms' => $ms];
    }

    public static function lastRun(): ?array { return Db::one('SELECT * FROM build_runs ORDER BY id DESC LIMIT 1'); }
    public static function lastGoodRun(): ?array { return Db::one("SELECT * FROM build_runs WHERE status = 'ok' ORDER BY id DESC LIMIT 1"); }

    public static function sitemap(): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
        foreach (Pages::all() as $key => $p) {
            if (!Pages::isLive($p) || !$p['has_url'] || $p['noindex']) continue;
            $urls = [];
            foreach (Languages::enabled() as $code => $l) $urls[$code] = Urls::absolute(Urls::path($key, $code));
            foreach ($urls as $code => $u) {
                $x .= "  <url>\n    <loc>" . htmlspecialchars($u, ENT_XML1) . "</loc>\n";
                foreach ($urls as $c2 => $u2) $x .= '    <xhtml:link rel="alternate" hreflang="' . htmlspecialchars(Languages::all()[$c2]['html_lang'], ENT_XML1) . '" href="' . htmlspecialchars($u2, ENT_XML1) . '"/>' . "\n";
                $x .= '    <xhtml:link rel="alternate" hreflang="x-default" href="' . htmlspecialchars($urls['en'], ENT_XML1) . '"/>' . "\n  </url>\n";
            }
        }
        return $x . "</urlset>\n";
    }

    public static function robots(): string
    {
        return "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /api/\n\nSitemap: " . Urls::absolute('/sitemap.xml') . "\n";
    }
}
