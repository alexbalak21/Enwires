<?php
declare(strict_types=1);
namespace Enwires\Http;

use Enwires\{Config, Db, Languages, Util};
use Enwires\Render\{Renderer, SiteBuilder, Urls};
use Enwires\Service\{Pages, Redirects};

/**
 * Everything the web server does not serve as a static file lands here:
 * /admin, /api, old addresses (301), redirects, live rendering of a page whose compiled file
 * is missing, and the 404 page.
 */
final class App
{
    public static function handle(): void
    {
        try {
            Db::migrate();
            $uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
            $path = '/' . ltrim((string) preg_replace('#/+#', '/', rawurldecode($uri)), '/');
            if (str_contains($path, '..') || str_contains($path, "\0")) Response::text('404 Not Found', 404);

            if ($path === '/admin' || str_starts_with($path, '/admin/')) { Response::headers(true); Admin::dispatch($path); return; }
            if (str_starts_with($path, '/api/')) { Response::headers(); ContactApi::dispatch($path); return; }
            Response::headers();
            self::publicRoute($path);
        } catch (\Throwable $e) {
            error_log('[enwires] ' . $e);
            if (Config::get('debug')) Response::text((string) $e, 500);
            Response::text('Something went wrong. Please try again later.', 500);
        }
    }

    /** Language prefixes (fr|zh|ja) built from the languages table. */
    private static function prefixes(): array
    {
        $o = []; foreach (Languages::enabled() as $c => $l) if ($l['prefix'] !== '') $o[$c] = rtrim($l['prefix'], '/');
        return $o;
    }

    private static function publicRoute(string $path): void
    {
        $query = (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '') ? '?' . $_SERVER['QUERY_STRING'] : '';
        $prefixes = self::prefixes();
        $langRe = $prefixes ? implode('|', array_map('preg_quote', $prefixes)) : '(?!)';

        // 1. Old addresses
        if ($path === '/set-lang.php') self::oldSetLang($prefixes);
        if (preg_match('#^/(?:(' . $langRe . ')/)?(index|product|contact)\.php$#', $path, $m)) {
            $lang = $m[1] !== '' ? (array_search($m[1], $prefixes, true) ?: 'en') : 'en';
            $key = $m[2] === 'index' ? 'home' : $m[2];
            Response::redirect(Pages::get($key) ? Urls::path($key, $lang) : Urls::home($lang));
        }

        // 2. Generated files that are missing: serve them live
        if ($path === '/sitemap.xml') Response::text(SiteBuilder::sitemap(), 200, 'application/xml');
        if ($path === '/robots.txt') Response::text(SiteBuilder::robots(), 200);
        if (preg_match('#\.[A-Za-z0-9]{1,6}$#', $path)) Response::text('404 Not Found', 404);   // a missing image or script is not a page

        // 3. Language prefix
        $lang = 'en'; $rest = ltrim($path, '/'); $base = '/';
        if (preg_match('#^(' . $langRe . ')(?:/(.*))?$#', $rest, $m)) {
            $lang = array_search($m[1], $prefixes, true) ?: 'en';
            $rest = $m[2] ?? '';
            if ($path === '/' . $m[1]) Response::redirect('/' . $m[1] . '/' . $query);
            $base = '/' . $m[1] . '/';
        }

        // 4. One canonical spelling: no trailing slash, lower case
        if ($rest !== '' && str_ends_with($rest, '/')) Response::redirect($base . rtrim($rest, '/') . $query);
        $map = Pages::slugMap($lang);
        $lower = strtolower($rest);
        if ($rest !== $lower && (isset($map[$lower]) || Redirects::find($lang, $lower))) Response::redirect($base . $lower . $query);

        // 5. A live page: render it from the published version
        if (isset($map[$rest])) {
            $key = $map[$rest];
            $contact = self::contactState();
            $html = Renderer::page($key, $lang, Pages::document($key, 'published') ?? Pages::emptyDocument(), ['contact' => $contact]);
            Response::html($html, 200, ['Cache-Control: no-cache']);
        }

        // 6. Redirects
        if ($r = Redirects::find($lang, $rest)) {
            $to = Redirects::target($r, $lang);
            Response::redirect($to . (($to[0] ?? '') === '/' ? $query : ''), (int) $r['code']);
        }

        // 7. Not found
        self::notFound($lang);
    }

    public static function notFound(string $lang): never
    {
        $doc = Pages::get('notfound') ? Pages::document('notfound', 'published') : null;
        if (!$doc) Response::text('404 Not Found', 404);
        Response::html(Renderer::page('notfound', $lang, $doc), 404, ['Cache-Control: no-store']);
    }

    /** State shown on a page after the contact form was posted without JavaScript (?sent=1 or ?err=name,email). */
    private static function contactState(): ?array
    {
        if (isset($_GET['sent'])) return ['submitted' => true, 'errors' => []];
        if (isset($_GET['err']) && is_string($_GET['err'])) {
            $codes = array_values(array_intersect(explode(',', $_GET['err']), ['name', 'email', 'message', 'rate', 'mail']));
            return ['submitted' => false, 'errors' => $codes];
        }
        return null;
    }

    /** /set-lang.php?lang=fr&to=home  =>  301 to the page in that language. */
    private static function oldSetLang(array $prefixes): never
    {
        $lang = (string) ($_GET['lang'] ?? 'en');
        if (!Languages::get($lang)) $lang = 'en';
        $to = strtolower(basename((string) ($_GET['to'] ?? 'home')));
        $to = $to === '' || $to === 'index.php' ? 'home' : preg_replace('/\.php$/', '', $to);
        Response::redirect(($p = Pages::get((string) $to)) && Pages::isLive($p) && $p['has_url'] ? Urls::path((string) $to, $lang) : Urls::home($lang));
    }
}
