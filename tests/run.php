<?php
declare(strict_types=1);
// Dependency-free test runner:  php tests/run.php
define('ENW_TESTING', true);
require dirname(__DIR__) . '/src/bootstrap.php';

use Enwires\{Config, Db, Languages, Settings, Util};
use Enwires\Content\{Resolver, Validator};
use Enwires\Html\Sanitizer;
use Enwires\Http\ContactApi;
use Enwires\Render\{Renderer, SiteBuilder, Urls};
use Enwires\Service\{LegacyImporter, Pages, Redirects};

$pass = 0; $fail = 0; $cur = '';
function t(string $name, callable $fn): void
{
    global $pass, $fail, $cur; $cur = $name;
    try { $fn(); $pass++; echo "  ok   $name\n"; }
    catch (\Throwable $e) { $fail++; echo "  FAIL $name\n       " . str_replace("\n", "\n       ", $e->getMessage()) . "\n"; }
}
function eq(mixed $a, mixed $b, string $msg = ''): void { if ($a !== $b) throw new \RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($b, true) . ', got ' . var_export($a, true)); }
function ok(bool $c, string $msg = 'assertion failed'): void { if (!$c) throw new \RuntimeException($msg); }
function has(string $hay, string $needle, string $msg = ''): void { if (!str_contains($hay, $needle)) throw new \RuntimeException(($msg ?: 'missing') . ": $needle"); }
function hasNot(string $hay, string $needle, string $msg = ''): void { if (str_contains($hay, $needle)) throw new \RuntimeException(($msg ?: 'unexpected') . ": $needle"); }

// ---- isolated environment: temp storage + temp public dir (assets are symlinked from the real one)
$tmp = sys_get_temp_dir() . '/enw-test-' . bin2hex(random_bytes(4));
mkdir("$tmp/storage", 0775, true); mkdir("$tmp/public", 0775, true);
symlink(dirname(__DIR__) . '/public/assets', "$tmp/public/assets");
Config::override(['storage_dir' => "$tmp/storage", 'public_dir' => "$tmp/public", 'db_path' => "$tmp/storage/test.sqlite", 'site_url' => 'https://example.test']);
Db::migrate(); Languages::seed();
register_shutdown_function(fn() => Util::rmTree($tmp));

echo "Sanitizer\n";
t('keeps allowed inline markup', fn() => eq(Sanitizer::inline('a <strong>b</strong> <em>c</em><br>d'), 'a <strong>b</strong> <em>c</em><br>d'));
t('removes script with its content', fn() => eq(Sanitizer::inline('x<script>alert(1)</script>y'), 'xy'));
t('removes event handlers', fn() => eq(Sanitizer::inline('<strong onclick="x()">b</strong>'), '<strong>b</strong>'));
t('drops javascript: links', fn() => hasNot(Sanitizer::inline('<a href="javascript:alert(1)">x</a>'), 'javascript'));
t('drops obfuscated javascript: links', fn() => hasNot(Sanitizer::inline("<a href=\"java\tscript:alert(1)\">x</a>"), 'script:'));
t('drops data: links', fn() => hasNot(Sanitizer::inline('<a href="data:text/html;base64,AAAA">x</a>'), 'data:'));
t('keeps https and mailto links', function () { has(Sanitizer::inline('<a href="https://a.test/x">x</a>'), 'href="https://a.test/x"'); has(Sanitizer::inline('<a href="mailto:a@b.c">x</a>'), 'mailto:'); });
t('target=_blank gets rel=noopener', fn() => has(Sanitizer::inline('<a href="https://a.test" target="_blank">x</a>'), 'noopener'));
t('unwraps unknown tags, keeps text', fn() => eq(Sanitizer::inline('<div><h1>hi</h1></div>'), 'hi'));
t('removes iframes, svg and forms entirely', fn() => eq(Sanitizer::inline('a<iframe src="//x"></iframe><svg onload=1></svg><form><input></form>b'), 'ab'));
t('span keeps only approved classes', function () { has(Sanitizer::inline('<span class="text-lg">x</span>'), 'class="text-lg"'); hasNot(Sanitizer::inline('<span class="evil">x</span>'), 'span'); });
t('plain text is escaped', fn() => eq(Sanitizer::inline('a < b & c'), 'a &lt; b &amp; c'));
t('entities become characters', fn() => eq(Sanitizer::inline('a &mdash; b'), 'a — b'));
t('style attributes are dropped', fn() => hasNot(Sanitizer::inline('<strong style="x:expression(1)">b</strong>'), 'style'));

echo "Content\n";
$block = ['id' => 'b1', 'type' => 'cta', 'props' => ['bg' => 'charcoal', 'button_link' => 'page:contact'], 'i18n' => ['en' => ['heading' => 'Hello', 'button' => 'Go'], 'fr' => ['heading' => 'Bonjour', 'button' => '']]];
t('resolver: own language wins', fn() => eq(Resolver::fields($block, 'fr')['heading'], 'Bonjour'));
t('resolver: blank translation falls back to English', fn() => eq(Resolver::fields($block, 'fr')['button'], 'Go'));
t('resolver: missing language falls back to English', fn() => eq(Resolver::fields($block, 'ja')['heading'], 'Hello'));
t('resolver: invalid select value falls back to default', fn() => eq(Resolver::fields(['type' => 'cta', 'props' => ['bg' => 'nope']] + $block, 'en')['bg'], 'charcoal'));
t('resolver: fallback detection', function () use ($block) { ok(Resolver::isFallback($block, 'fr', ['button'])); ok(!Resolver::isFallback($block, 'fr', ['heading'])); });
t('validator: unknown block type is rejected', function () { [, $e] = Validator::normalise(['blocks' => [['type' => 'evil']]]); ok(count($e) === 1); });
t('validator: bad image name is rejected', function () { [, $e] = Validator::normalise(['blocks' => [['type' => 'figure', 'props' => ['image' => ['src' => '../../etc/passwd']]]]]); ok($e !== []); });
t('validator: javascript link is rejected', function () { [, $e] = Validator::normalise(['blocks' => [['type' => 'cta', 'props' => ['button_link' => 'javascript:alert(1)']]]]); ok($e !== []); });
t('validator: unknown fields are dropped', function () { [$d] = Validator::normalise(['blocks' => [['type' => 'cta', 'props' => ['bg' => 'bg', 'hack' => 1], 'i18n' => ['en' => ['heading' => 'x', 'hack' => 'y']]]]]); ok(!isset($d['blocks'][0]['props']['hack']) && !isset($d['blocks'][0]['i18n']['en']['hack'])); });
t('validator: rich text is sanitized when stored', function () { [$d] = Validator::normalise(['blocks' => [['type' => 'cta', 'i18n' => ['en' => ['heading' => 'a<script>x</script><strong>b</strong>']]]]]); eq($d['blocks'][0]['i18n']['en']['heading'], 'a<strong>b</strong>'); });
t('validator: unknown language is dropped', function () { [$d] = Validator::normalise(['blocks' => [['type' => 'cta', 'i18n' => ['xx' => ['heading' => 'x']]]]]); eq($d['blocks'][0]['i18n'], []); });

echo "Pages, slugs, drafts, history\n";
$home = ['schema' => 1, 'meta' => ['en' => ['title' => 'Home', 'description' => 'd']], 'blocks' => [['id' => 'h1', 'type' => 'hero', 'props' => ['cta_primary_link' => 'page:about'], 'i18n' => ['en' => ['headline' => 'Hi', 'cta_primary' => 'About']]]]];
Pages::create('home', 'Home', ['en' => ''], $home, 'published', true, true, false);
Pages::create('about', 'About', ['en' => 'about', 'fr' => 'a-propos'], ['blocks' => [['id' => 'a1', 'type' => 'page-intro', 'i18n' => ['en' => ['heading' => 'About us']]]]], 'published', false, true, false);
Pages::create('notfound', '404', [], ['blocks' => [['id' => 'n1', 'type' => 'page-intro', 'i18n' => ['en' => ['heading' => 'Not found']]]]], 'published', true, false, true);
Settings::set('site', array_merge(Settings::site(), ['nav' => ['home', 'about'], 'footer_nav' => ['home']]));
t('slug: reserved word rejected', fn() => ok(Pages::slugError('x', 'en', 'admin') !== null));
t('slug: language prefix rejected', fn() => ok(Pages::slugError('x', 'en', 'fr') !== null));
t('slug: bad characters rejected', fn() => ok(Pages::slugError('x', 'en', 'Hello World') !== null));
t('slug: duplicate rejected', fn() => ok(Pages::slugError('x', 'en', 'about') !== null));
t('slug: empty only for home', function () { ok(Pages::slugError('home', 'en', '') === null); ok(Pages::slugError('other', 'en', '') !== null); });
t('slug: language falls back to English', function () { $p = Pages::get('about'); eq(Pages::slug($p, 'fr'), 'a-propos'); eq(Pages::slug($p, 'ja'), 'about'); });
t('urls: localized path', function () { eq(Urls::path('about', 'fr'), '/fr/a-propos'); eq(Urls::path('home', 'fr'), '/fr/'); eq(Urls::path('about', 'en'), '/about'); eq(Urls::file('home', 'en'), 'index.html'); eq(Urls::file('about', 'fr'), 'fr/a-propos.html'); });
t('draft: conflict on stale revision', function () use ($home) {
    $p = Pages::get('about'); $rev = (int) $p['revision'];
    $d = Pages::document('about', 'draft'); $d['blocks'][0]['i18n']['en']['heading'] = 'v2';
    $r1 = Pages::saveDraft('about', $d, null, $rev); ok($r1['ok'] && $r1['revision'] === $rev + 1, 'first save');
    $d['blocks'][0]['i18n']['en']['heading'] = 'v3';
    $r2 = Pages::saveDraft('about', $d, null, $rev); ok(!$r2['ok'] && !empty($r2['conflict']), 'second save with old revision must conflict');
});
t('draft: unchanged save does not bump revision', function () { $p = Pages::get('about'); $r = Pages::saveDraft('about', Pages::document('about', 'draft'), null, (int) $p['revision']); ok($r['ok'] && $r['changed'] === false); });
t('draft is not live until published', function () { eq(Pages::document('about', 'published')['blocks'][0]['i18n']['en']['heading'], 'About us'); ok(Pages::hasUnpublishedChanges(Pages::get('about'))); });
t('publish + history + restore', function () {
    $r = Pages::publish('about', null, 'second'); ok($r['ok']);
    eq(Pages::document('about', 'published')['blocks'][0]['i18n']['en']['heading'], 'v2');
    $v = Pages::versions('about'); ok(count($v) >= 2, 'two published versions');
    $first = end($v);
    ok(Pages::restore('about', (int) $first['id'], null)['ok']);
    eq(Pages::document('about', 'draft')['blocks'][0]['i18n']['en']['heading'], 'About us', 'draft restored');
    eq(Pages::document('about', 'published')['blocks'][0]['i18n']['en']['heading'], 'v2', 'live untouched by restore');
});
t('slug change creates an automatic redirect', function () {
    eq(Pages::setSlugs('about', ['en' => 'about-us']), []);
    $r = Redirects::find('en', 'about'); ok($r !== null && (int) $r['code'] === 301 && $r['target_page_key'] === 'about');
    Pages::setSlugs('about', ['en' => 'about']);   // change back: the old redirect must not shadow the page
});
t('redirects: loop and live-page shadowing refused', function () {
    ok(Redirects::add('about', null, 'home', null) !== null, 'live page cannot be redirected');
    ok(Redirects::add('x1', null, 'home', null) === null, 'valid redirect');
    ok(Redirects::add('x1', null, 'home', null) !== null, 'duplicate');
    ok(Redirects::add('', null, 'home', null) !== null, 'empty');
    ok(Redirects::add('y', null, null, 'javascript:alert(1)') !== null, 'bad url');
});

echo "Rendering and build\n";
t('render: head has canonical, hreflang, and the compiled text', function () {
    $html = Renderer::page('about', 'fr', Pages::document('about', 'published'));
    has($html, '<link rel="canonical" href="https://example.test/fr/a-propos">'); has($html, 'hreflang="x-default" href="https://example.test/about"'); has($html, '<html lang="fr">'); has($html, 'v2', 'English text shown in French (fallback)');
});
t('render: output escapes hostile text', function () {
    $d = ['blocks' => [['id' => 'x', 'type' => 'page-intro', 'i18n' => ['en' => ['heading' => '<img src=x onerror=alert(1)>"><script>1</script>']]]]];
    $h = Renderer::page('about', 'en', $d); hasNot($h, '<script>1'); hasNot($h, 'onerror');
});
t('render: preview is noindex and tags blocks', function () { $h = Renderer::page('about', 'en', Pages::document('about', 'draft'), ['preview' => true]); has($h, 'noindex'); has($h, 'data-enw-block="a1"'); });
t('render: draft page is noindex', function () { Pages::setStatus('about', 'draft'); has(Renderer::page('about', 'en', Pages::document('about', 'draft')), 'noindex'); Pages::setStatus('about', 'published'); });
t('build: writes every page in every language', function () use ($tmp) {
    $r = SiteBuilder::build(); ok($r['ok'], implode('; ', $r['errors'])); eq($r['pages'], 2);
    foreach (['index.html', 'about.html', 'fr/index.html', 'fr/a-propos.html', 'ja/about.html', 'zh/index.html'] as $f) ok(is_file("$tmp/public/_site/$f"), "missing $f");
    ok(is_file("$tmp/public/sitemap.xml") && is_file("$tmp/public/robots.txt"));
});
t('build: sitemap has hreflang alternates and no noindex pages', function () use ($tmp) { $s = file_get_contents("$tmp/public/sitemap.xml"); has($s, 'https://example.test/fr/a-propos'); has($s, 'hreflang="x-default"'); hasNot($s, '404'); });
t('build: robots.txt blocks admin and points to the sitemap', function () use ($tmp) { $s = file_get_contents("$tmp/public/robots.txt"); has($s, 'Disallow: /admin/'); has($s, 'Sitemap: https://example.test/sitemap.xml'); });
t('build: no leftovers after a swap', function () use ($tmp) { ok(!is_dir("$tmp/public/_site.next") && !is_dir("$tmp/public/_site.old")); });
t('build: second build replaces content atomically', function () use ($tmp) {
    $d = Pages::document('about', 'draft'); $d['blocks'][0]['i18n']['en']['heading'] = 'Changed heading';
    Pages::saveDraft('about', $d, null, (int) Pages::get('about')['revision']); Pages::publish('about', null);
    ok(SiteBuilder::build()['ok']); has(file_get_contents("$tmp/public/_site/about.html"), 'Changed heading');
});
t('build: refuses a link to a page that is not live', function () {
    Pages::create('secret', 'Secret', ['en' => 'secret'], null, 'draft');
    $d = Pages::document('home', 'draft'); $d['blocks'][0]['props']['cta_primary_link'] = 'page:secret';
    Pages::saveDraft('home', $d, null, (int) Pages::get('home')['revision']);
    Pages::publish('home', null);
    $v = SiteBuilder::validate(); ok($v !== [] && str_contains(implode(' ', $v), 'secret'), 'validate must report it');
    $r = SiteBuilder::build(); ok(!$r['ok'], 'build must fail');
});
t('build: failed build leaves the previous site in place', function () use ($tmp) { has(file_get_contents("$tmp/public/_site/about.html"), 'Changed heading'); ok(is_file("$tmp/public/_site/index.html")); });
t('build: missing image is reported', function () {
    $d = Pages::document('home', 'draft'); $d['blocks'][0]['props']['cta_primary_link'] = 'page:about'; $d['blocks'][] = ['id' => 'f1', 'type' => 'figure', 'props' => ['image' => ['src' => 'does-not-exist.jpg']]];
    Pages::saveDraft('home', $d, null, (int) Pages::get('home')['revision']); Pages::publish('home', null);
    ok(str_contains(implode(' ', SiteBuilder::validate()), 'does-not-exist.jpg'));
});
t('build: lock refuses a concurrent build', function () use ($tmp) {
    $l = fopen("$tmp/storage/build.lock", 'c'); flock($l, LOCK_EX);
    $r = SiteBuilder::build(); ok(!$r['ok'] && str_contains($r['errors'][0], 'Another build')); flock($l, LOCK_UN); fclose($l);
});

echo "Contact token\n";
t('token: valid after 3 s, rejected before, forged and expired', function () {
    $t = ContactApi::issueToken(time() - 10); ok(ContactApi::tokenOk($t), 'valid');
    ok(!ContactApi::tokenOk(ContactApi::issueToken(time())), 'too fast');
    ok(!ContactApi::tokenOk(ContactApi::issueToken(time() - 8000)), 'expired');
    ok(!ContactApi::tokenOk(substr($t, 0, -1) . (substr($t, -1) === '0' ? '1' : '0')), 'forged'); ok(!ContactApi::tokenOk('garbage'));
});

echo "Legacy importer\n";
t('imports a legacy export and converts links', function () use ($tmp) {
    $dir = "$tmp/legacy"; mkdir("$dir/content", 0775, true);
    file_put_contents("$dir/content/structure.json", json_encode(['home' => [['id' => 'home_hero', 'type' => 'hero', 'shared' => ['cta_primary_link' => 'product.php', 'cta_secondary_link' => 'contact.php']], ['id' => 'x', 'type' => 'video', 'shared' => []]], 'product' => []]));
    file_put_contents("$dir/content/en.json", json_encode(['blocks' => ['home_hero' => ['headline' => 'Hello']], 'home' => ['meta' => ['title' => 'Home']], 'product' => ['meta' => ['title' => 'Product']], 'contact' => ['hero' => ['title' => 'Talk'], 'form' => ['submit' => 'Send'], 'info' => []], 'nav' => ['home' => 'Home'], 'site' => ['tagline' => 'tag']]));
    file_put_contents("$dir/content/fr.json", json_encode(['blocks' => ['home_hero' => ['headline' => 'Bonjour']], 'home' => ['meta' => ['title' => 'Accueil']], 'nav' => [], 'site' => []]));
    $tmp2 = "$tmp/storage/imp.sqlite"; Config::override(['db_path' => $tmp2]); Db::reset(); Languages::reset(); Pages::reset(); Db::migrate();
    $r = LegacyImporter::run($dir);
    $doc = Pages::document('home', 'published');
    eq($doc['blocks'][0]['props']['cta_primary_link'], 'page:product'); eq($doc['blocks'][0]['i18n']['fr']['headline'], 'Bonjour'); eq($doc['meta']['fr']['title'], 'Accueil');
    ok(count($doc['blocks']) === 1 && in_array('block x on home: type "video" is not supported yet', $r['skipped'], true), 'unsupported block reported, not silently dropped');
    ok(Pages::get('contact') !== null && Pages::get('notfound') !== null);
    eq(array_keys(Languages::enabled()), ['en', 'fr']);
});

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
