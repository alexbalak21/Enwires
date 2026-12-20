<?php
declare(strict_types=1);
namespace Enwires\Http;

use Enwires\{Config, Db, Languages, Settings, Util};
use Enwires\Blocks\Registry;
use Enwires\Render\{Renderer, SiteBuilder, Urls, View};
use Enwires\Service\{Health, Media, Pages, Redirects};

/** The admin: server-rendered screens, no client framework. Every state-changing request needs the CSRF token. */
final class Admin
{
    private static string $lang = 'en';

    public static function dispatch(string $path): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $p = '/' . trim(substr($path, strlen('/admin')), '/');
        Auth::start();

        if ($p === '/login') { $method === 'POST' ? self::loginPost() : self::loginForm(); }
        if (!Auth::user()) Response::redirect('/admin/login', 302);
        if ($method === 'POST' && !Auth::csrfOk()) Response::text('Your session expired or the request was not valid. Go back, reload the page and try again.', 403);

        $routes = [
            ['GET',  '#^/$#', 'dashboard'], ['POST', '#^/logout$#', 'logout'], ['POST', '#^/build$#', 'build'],
            ['GET',  '#^/pages$#', 'pages'], ['POST', '#^/pages/new$#', 'pageNew'],
            ['GET',  '#^/pages/([a-z0-9_]+)$#', 'pageEdit'], ['POST', '#^/pages/([a-z0-9_]+)$#', 'pageEditPost'],
            ['GET',  '#^/pages/([a-z0-9_]+)/settings$#', 'pageSettings'], ['POST', '#^/pages/([a-z0-9_]+)/settings$#', 'pageSettingsPost'],
            ['GET',  '#^/pages/([a-z0-9_]+)/history$#', 'pageHistory'], ['POST', '#^/pages/([a-z0-9_]+)/restore/(\d+)$#', 'pageRestore'],
            ['GET',  '#^/preview/([a-z0-9_]+)/([a-z]{2})$#', 'preview'],
            ['GET',  '#^/media$#', 'media'], ['POST', '#^/media$#', 'mediaPost'],
            ['GET',  '#^/inbox$#', 'inbox'], ['POST', '#^/inbox/(\d+)$#', 'inboxPost'],
            ['GET',  '#^/redirects$#', 'redirects'], ['POST', '#^/redirects$#', 'redirectsPost'],
            ['GET',  '#^/site$#', 'site'], ['POST', '#^/site$#', 'sitePost'],
            ['GET',  '#^/users$#', 'users'], ['GET', '#^/health$#', 'health'],
        ];
        $adminOnly = ['build', 'redirects', 'redirectsPost', 'site', 'sitePost', 'users', 'health'];
        foreach ($routes as [$m, $re, $fn]) {
            if ($m === $method && preg_match($re, $p, $mm)) {
                if (in_array($fn, $adminOnly, true) && !Auth::isAdmin()) Response::text('This screen is for administrators.', 403);
                self::$fn(...array_slice($mm, 1));
                return;
            }
        }
        Response::text('Not found', 404);
    }

    // ---- plumbing ---------------------------------------------------------------------------------

    private static function view(string $tpl, array $vars = [], int $status = 200): never
    {
        $vars += ['user' => Auth::user(), 'csrf' => Auth::csrf(), 'flash' => self::takeFlash(), 'title' => 'Admin'];
        $body = View::render('admin/' . $tpl, $vars);
        Response::html(View::render('admin/layout', $vars + ['body' => $body]), $status);
    }
    private static function flash(string $kind, string|array $msg): void { Auth::start(); $_SESSION['flash'][] = [$kind, $msg]; }
    private static function takeFlash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
    private static function back(string $to): never { Response::redirect($to, 303); }
    private static function uid(): ?int { return Auth::user()['id'] ?? null; }
    private static function pageOr404(string $key): array { return Pages::get($key) ?? Response::text('Unknown page', 404); }
    private static function lang(): string { $l = (string) ($_GET['lang'] ?? $_POST['lang'] ?? 'en'); return Languages::get($l) ? $l : 'en'; }

    // ---- auth ---------------------------------------------------------------------------------------

    private static function loginForm(?string $error = null): never
    {
        $body = View::render('admin/login', ['error' => $error, 'csrf' => Auth::csrf()]);
        Response::html($body);
    }
    private static function loginPost(): never
    {
        if (!Auth::csrfOk()) self::loginForm('Your session expired. Try again.');
        $err = Auth::attempt((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
        if ($err) self::loginForm($err);
        self::back('/admin/');
    }
    private static function logout(): never { Auth::audit('logout'); Auth::logout(); Response::redirect('/admin/login', 303); }

    // ---- dashboard / build / health --------------------------------------------------------------------

    private static function dashboard(): never
    {
        $pages = Pages::all();
        $drafts = array_filter($pages, fn($p) => $p['status'] !== 'archived' && Pages::hasUnpublishedChanges($p));
        self::view('dashboard', [
            'title' => 'Dashboard', 'pages' => $pages, 'drafts' => $drafts, 'run' => SiteBuilder::lastRun(),
            'unread' => (int) Db::one('SELECT COUNT(*) c FROM inbox WHERE read_at IS NULL')['c'],
            'failedMail' => (int) Db::one("SELECT COUNT(*) c FROM inbox WHERE mail_status = 'failed'")['c'],
        ]);
    }
    private static function build(): never
    {
        $r = SiteBuilder::build();
        $r['ok'] ? self::flash('ok', "Site rebuilt: {$r['pages']} pages, {$r['files']} files, {$r['ms']} ms.") : self::flash('error', $r['errors']);
        Auth::audit('build', null, null, ['ok' => $r['ok']]);
        self::back('/admin/');
    }
    private static function health(): never { self::view('health', ['title' => 'Health', 'checks' => Health::check(), 'run' => SiteBuilder::lastRun()]); }
    private static function users(): never { self::view('users', ['title' => 'Users', 'rows' => Db::all('SELECT id,email,name,role,is_active,last_login_at FROM users ORDER BY id')]); }

    // ---- pages list / create ------------------------------------------------------------------------------

    private static function pages(): never { self::view('pages', ['title' => 'Pages', 'pages' => Pages::all(), 'languages' => Languages::enabled()]); }

    private static function pageNew(): never
    {
        $label = trim((string) ($_POST['label'] ?? ''));
        $slug = Util::slug((string) ($_POST['slug'] ?? $label));
        if ($label === '') { self::flash('error', 'Give the page a name.'); self::back('/admin/pages'); }
        $key = preg_replace('/[^a-z0-9_]/', '_', strtolower(Util::slug($label) ?: 'page'));
        $key = str_replace('-', '_', $key); $base = $key; $n = 2;
        while (Pages::get($key)) $key = $base . '_' . $n++;
        if ($e = Pages::slugError($key, 'en', $slug)) { self::flash('error', $e); self::back('/admin/pages'); }
        Pages::create($key, $label, ['en' => $slug], null, 'draft', false, true, true, self::uid());
        Auth::audit('page.create', 'page', $key);
        self::back('/admin/pages/' . $key);
    }

    // ---- page editor ------------------------------------------------------------------------------------------

    private static function pageEdit(string $key): never
    {
        $page = self::pageOr404($key); $lang = self::lang();
        $doc = Pages::document($key, 'draft') ?? Pages::emptyDocument();
        self::view('page-edit', [
            'title' => 'Edit: ' . $page['label'], 'page' => $page, 'doc' => $doc, 'lang' => $lang, 'languages' => Languages::enabled(),
            'types' => Registry::types(), 'images' => Media::list(), 'pagesAll' => Pages::all(), 'dirty' => Pages::hasUnpublishedChanges($page),
        ]);
    }

    /** Rebuild the document from the posted form (current language's texts, shared props, order), then apply the action. */
    private static function pageEditPost(string $key): never
    {
        $page = self::pageOr404($key); $lang = self::lang();
        $existing = Pages::document($key, 'draft') ?? Pages::emptyDocument();
        $doc = self::docFromForm($existing, $lang);
        $action = (string) ($_POST['action'] ?? 'save');
        $anchor = '';

        if (preg_match('/^(up|down|dup|del):([A-Za-z0-9_-]+)$/', $action, $m)) {
            $doc['blocks'] = self::blockAction($doc['blocks'], $m[1], $m[2]); $anchor = '#b-' . $m[2];
        } elseif ($action === 'add' || str_starts_with($action, 'add-after:')) {
            $type = (string) ($_POST['new_type'] ?? '');
            if (Registry::has($type)) {
                $nb = self::newBlock($type);
                $after = str_starts_with($action, 'add-after:') ? substr($action, 10) : '';
                $pos = count($doc['blocks']);
                foreach ($doc['blocks'] as $i => $b) if ($b['id'] === $after) $pos = $i + 1;
                if ($action === 'add' && ($_POST['at'] ?? '') === 'start') $pos = 0;
                array_splice($doc['blocks'], $pos, 0, [$nb]);
                $anchor = '#b-' . $nb['id'];
            }
        } elseif (preg_match('/^row-add:([A-Za-z0-9_-]+):([a-z_]+)$/', $action, $m)) {
            foreach ($doc['blocks'] as &$b) if ($b['id'] === $m[1]) { $b['props'][$m[2]][] = ['id' => 'r' . bin2hex(random_bytes(3)), 'src' => '']; }
            unset($b); $anchor = '#b-' . $m[1];
        } elseif (preg_match('/^row-del:([A-Za-z0-9_-]+):([a-z_]+):([A-Za-z0-9_-]+)$/', $action, $m)) {
            foreach ($doc['blocks'] as &$b) if ($b['id'] === $m[1]) { $b['props'][$m[2]] = array_values(array_filter((array) ($b['props'][$m[2]] ?? []), fn($r) => ($r['id'] ?? '') !== $m[3])); }
            unset($b); $anchor = '#b-' . $m[1];
        }

        $res = Pages::saveDraft($key, $doc, self::uid(), (int) ($_POST['revision'] ?? 0));
        if (!$res['ok']) {
            self::flash('error', $res['errors'] ?? ['Could not save.']);
            self::back("/admin/pages/$key?lang=$lang");
        }
        if ($action === 'publish') {
            $r = self::publishAndBuild($key, trim((string) ($_POST['note'] ?? '')));
            $r['ok'] ? self::flash('ok', "Published. The site was rebuilt in {$r['ms']} ms.") : self::flash('error', $r['errors']);
            Auth::audit('page.publish', 'page', $key, ['ok' => $r['ok']]);
        } elseif ($action === 'save') self::flash('ok', 'Draft saved.');
        self::back("/admin/pages/$key?lang=$lang" . $anchor);
    }

    /** Publish, then validate the whole site; if the site would not build, undo the publish. */
    private static function publishAndBuild(string $key, ?string $note): array
    {
        $fail = null;
        try {
            Db::tx(function () use ($key, $note, &$fail) {
                $r = Pages::publish($key, self::uid(), $note ?: null);
                if (!$r['ok']) { $fail = $r['errors']; throw new \RuntimeException('rollback'); }
                Pages::reset();
                $v = SiteBuilder::validate();
                if ($v) { $fail = $v; throw new \RuntimeException('rollback'); }
            });
        } catch (\RuntimeException $e) { if ($e->getMessage() !== 'rollback') throw $e; }
        Pages::reset();
        if ($fail) return ['ok' => false, 'errors' => array_merge(['Not published: the site would not build.'], $fail), 'ms' => 0];
        return SiteBuilder::build();
    }

    private static function newBlock(string $type): array
    {
        $props = [];
        foreach (Registry::get($type)['fields'] as $f) if (array_key_exists('default', $f) && in_array($f['type'], ['select', 'link', 'checkbox'], true)) $props[$f['name']] = $f['default'];
        return ['id' => 'b_' . bin2hex(random_bytes(4)), 'type' => $type, 'props' => $props, 'i18n' => []];
    }

    private static function blockAction(array $blocks, string $op, string $id): array
    {
        $i = null; foreach ($blocks as $k => $b) if ($b['id'] === $id) $i = $k;
        if ($i === null) return $blocks;
        if ($op === 'del') array_splice($blocks, $i, 1);
        elseif ($op === 'dup') { $c = $blocks[$i]; $c['id'] = 'b_' . bin2hex(random_bytes(4)); array_splice($blocks, $i + 1, 0, [$c]); }
        elseif ($op === 'up' && $i > 0) [$blocks[$i - 1], $blocks[$i]] = [$blocks[$i], $blocks[$i - 1]];
        elseif ($op === 'down' && $i < count($blocks) - 1) [$blocks[$i + 1], $blocks[$i]] = [$blocks[$i], $blocks[$i + 1]];
        return array_values($blocks);
    }

    private static function docFromForm(array $existing, string $lang): array
    {
        $byId = []; foreach ($existing['blocks'] ?? [] as $b) $byId[$b['id']] = $b;
        $blocks = [];
        foreach ((array) ($_POST['order'] ?? []) as $id) {
            $id = (string) $id; $in = $_POST['blocks'][$id] ?? null;
            if (!is_array($in) || !isset($byId[$id])) continue;
            $b = $byId[$id];
            $b['props'] = self::normaliseRows((array) ($in['props'] ?? []));
            $texts = $in['i18n'][$lang] ?? [];
            $b['i18n'][$lang] = is_array($texts) ? $texts : [];
            $blocks[] = $b;
        }
        $meta = $existing['meta'] ?? [];
        if (isset($_POST['meta']) && is_array($_POST['meta'])) $meta[$lang] = array_intersect_key((array) $_POST['meta'], ['title' => 1, 'description' => 1, 'keywords' => 1]);
        return ['schema' => 1, 'meta' => $meta, 'blocks' => $blocks];
    }

    /** Posted row lists arrive as [0 => [...], 1 => [...]] already; make sure they are lists. */
    private static function normaliseRows(array $props): array
    {
        foreach ($props as $k => $v) if (is_array($v) && isset($v[0]) && is_array($v[0])) $props[$k] = array_values($v);
        return $props;
    }

    private static function preview(string $key, string $lang): never
    {
        self::pageOr404($key);
        if (!Languages::get($lang)) $lang = 'en';
        $doc = Pages::document($key, 'draft') ?? Pages::emptyDocument();
        if (isset($_GET['version'])) {
            $p = Pages::get($key);
            $v = Db::one('SELECT content FROM page_versions WHERE id = ? AND page_id = ?', [(int) $_GET['version'], $p['id']]);
            if ($v) $doc = Util::unjson($v['content']);
        }
        Response::html(Renderer::page($key, $lang, $doc, ['preview' => true]));
    }

    // ---- page settings / history --------------------------------------------------------------------------------

    private static function pageSettings(string $key): never
    {
        $page = self::pageOr404($key);
        self::view('page-settings', ['title' => 'Settings: ' . $page['label'], 'page' => $page, 'languages' => Languages::enabled(), 'linked' => Pages::linkedFrom($key)]);
    }
    private static function pageSettingsPost(string $key): never
    {
        $page = self::pageOr404($key);
        $action = (string) ($_POST['action'] ?? 'save');
        $rebuild = false;
        if ($action === 'archive' || $action === 'unarchive') {
            if ($page['is_system']) { self::flash('error', 'Built-in pages cannot be archived.'); self::back("/admin/pages/$key/settings"); }
            if ($action === 'archive' && Pages::linkedFrom($key) && empty($_POST['confirm_linked'])) { self::flash('error', 'Other pages or menus still link to this page. Tick the box to archive anyway.'); self::back("/admin/pages/$key/settings"); }
            Pages::setStatus($key, $action === 'archive' ? 'archived' : 'draft');
            if ($action === 'archive' && !empty($_POST['redirect_to']) && Pages::get((string) $_POST['redirect_to'])) {
                foreach (Languages::codes() as $l) { if (($s = Pages::slug($page, $l)) !== null && $s !== '') Redirects::add($s, $l, (string) $_POST['redirect_to'], null, 301, true); }
            }
            $rebuild = true; Auth::audit("page.$action", 'page', $key);
            self::flash('ok', $action === 'archive' ? 'Page archived.' : 'Page restored as a draft.');
        } else {
            $label = trim((string) ($_POST['label'] ?? ''));
            if ($label !== '') Db::run('UPDATE pages SET label = ? WHERE key = ?', [$label, $key]);
            Pages::setNoindex($key, !empty($_POST['noindex']));
            if ($page['has_url']) {
                $slugs = []; foreach (Languages::codes() as $l) { $s = trim((string) ($_POST['slug'][$l] ?? '')); if ($l === 'en' || $s !== '') $slugs[$l] = $s; }
                $errs = Pages::setSlugs($key, $slugs);
                if ($errs) { self::flash('error', $errs); self::back("/admin/pages/$key/settings"); }
            }
            $rebuild = Pages::isLive(Pages::get($key) ?? $page);
            Auth::audit('page.settings', 'page', $key);
            self::flash('ok', 'Settings saved.');
        }
        Pages::reset();
        if ($rebuild) { $r = SiteBuilder::build(); if (!$r['ok']) self::flash('error', array_merge(['The site was not rebuilt:'], $r['errors'])); }
        self::back("/admin/pages/$key/settings");
    }

    private static function pageHistory(string $key): never
    {
        $page = self::pageOr404($key);
        self::view('page-history', ['title' => 'History: ' . $page['label'], 'page' => $page, 'versions' => Pages::versions($key), 'languages' => Languages::enabled()]);
    }
    private static function pageRestore(string $key, string $id): never
    {
        $r = Pages::restore($key, (int) $id, self::uid());
        $r['ok'] ? self::flash('ok', 'Version restored into the draft. Review it, then publish.') : self::flash('error', $r['errors']);
        Auth::audit('page.restore', 'page', $key, ['version' => (int) $id]);
        self::back("/admin/pages/$key");
    }

    // ---- media / inbox / redirects / site ----------------------------------------------------------------------------

    private static function media(): never { self::view('media', ['title' => 'Images', 'images' => Media::list()]); }
    private static function mediaPost(): never
    {
        $r = isset($_FILES['image']) ? Media::upload($_FILES['image']) : ['ok' => false, 'error' => 'Choose an image first.'];
        $r['ok'] ? self::flash('ok', 'Uploaded: ' . $r['file']) : self::flash('error', $r['error']);
        self::back('/admin/media');
    }

    private static function inbox(): never { self::view('inbox', ['title' => 'Messages', 'rows' => Db::all('SELECT * FROM inbox ORDER BY id DESC LIMIT 200')]); }
    private static function inboxPost(string $id): never
    {
        if (($_POST['action'] ?? '') === 'delete') Db::run('DELETE FROM inbox WHERE id = ?', [(int) $id]);
        else Db::run('UPDATE inbox SET read_at = COALESCE(read_at, ?) WHERE id = ?', [Util::now(), (int) $id]);
        self::back('/admin/inbox');
    }

    private static function redirects(): never { self::view('redirects', ['title' => 'Redirects', 'rows' => Redirects::all(), 'pages' => Pages::all(), 'languages' => Languages::enabled()]); }
    private static function redirectsPost(): never
    {
        if (($_POST['action'] ?? '') === 'delete') { Redirects::delete((int) ($_POST['id'] ?? 0)); self::flash('ok', 'Redirect deleted.'); self::back('/admin/redirects'); }
        $target = (string) ($_POST['target'] ?? '');
        $isPage = str_starts_with($target, 'page:');
        $err = Redirects::add((string) ($_POST['from'] ?? ''), ($_POST['lang'] ?? '') ?: null, $isPage ? substr($target, 5) : null, $isPage ? null : trim($target), (int) ($_POST['code'] ?? 301));
        $err ? self::flash('error', $err) : self::flash('ok', 'Redirect added.');
        self::back('/admin/redirects');
    }

    private static function site(): never
    {
        $texts = []; foreach (Languages::enabled() as $c => $_) $texts[$c] = Util::unjson((Db::one('SELECT value FROM settings_i18n WHERE key = ? AND lang = ?', ['texts', $c])['value'] ?? '{}'));
        self::view('site', ['title' => 'Site settings', 'site' => Settings::site(), 'texts' => $texts, 'languages' => Languages::enabled(), 'pages' => Pages::all()]);
    }
    private static function sitePost(): never
    {
        $s = Settings::site();
        foreach (['location', 'email', 'contact_recipient'] as $k) $s[$k] = trim((string) ($_POST[$k] ?? ''));
        foreach (['email', 'contact_recipient'] as $k) if ($s[$k] !== '' && !filter_var($s[$k], FILTER_VALIDATE_EMAIL)) { self::flash('error', "Invalid email: {$s[$k]}"); self::back('/admin/site'); }
        $s['show_lang_switch'] = !empty($_POST['show_lang_switch']);
        $pick = fn($name) => array_values(array_filter((array) ($_POST[$name] ?? []), fn($k) => Pages::get((string) $k)));
        $s['nav'] = $pick('nav'); $s['footer_nav'] = $pick('footer_nav');
        Settings::set('site', $s);
        foreach (Languages::enabled() as $c => $_) {
            $t = (array) ($_POST['texts'][$c] ?? []);
            Settings::setI18n('texts', $c, [
                'tagline' => trim((string) ($t['tagline'] ?? '')), 'toggle_aria' => trim((string) ($t['toggle_aria'] ?? '')), 'logo_alt' => trim((string) ($t['logo_alt'] ?? '')),
                'badge_alt' => trim((string) ($t['badge_alt'] ?? '')), 'copyright' => trim((string) ($t['copyright'] ?? '')), 'nav' => array_map('trim', array_map('strval', (array) ($t['nav'] ?? []))),
            ]);
        }
        Auth::audit('site.settings');
        $r = SiteBuilder::build();
        $r['ok'] ? self::flash('ok', 'Saved. The site was rebuilt.') : self::flash('error', array_merge(['Saved, but the site was not rebuilt:'], $r['errors']));
        self::back('/admin/site');
    }
}
