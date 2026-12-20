<?php
declare(strict_types=1);
namespace Enwires\Service;

use Enwires\Content\Validator;
use Enwires\Db;
use Enwires\Languages;
use Enwires\Util;

/** Pages, slugs, drafts, published versions, history and restore. */
final class Pages
{
    private static ?array $cache = null;
    public static function reset(): void { self::$cache = null; }

    /** Every page row, keyed by page key, with its slugs: ['slugs' => [lang => slug]]. */
    public static function all(): array
    {
        if (self::$cache !== null) return self::$cache;
        $out = [];
        foreach (Db::all('SELECT * FROM pages ORDER BY id') as $p) { $p['slugs'] = []; $out[$p['key']] = $p; }
        $byId = []; foreach ($out as $k => $p) $byId[$p['id']] = $k;
        foreach (Db::all('SELECT page_id, lang, slug FROM page_slugs') as $s) {
            if (isset($byId[$s['page_id']])) $out[$byId[$s['page_id']]]['slugs'][$s['lang']] = $s['slug'];
        }
        return self::$cache = $out;
    }
    public static function get(string $key): ?array { return self::all()[$key] ?? null; }
    public static function isLive(array $p): bool { return $p['status'] === 'published' && $p['published_version_id']; }

    /** Slug in a language: its own, else the English one. Null when the page has no URL. */
    public static function slug(array $p, string $lang): ?string
    {
        if (!$p['has_url']) return null;
        $s = $p['slugs'][$lang] ?? null;
        return ($s !== null && ($s !== '' || $p['key'] === 'home')) ? $s : ($p['slugs']['en'] ?? '');
    }

    /** slug => page key for the live pages of one language (explicit slugs win over English fallbacks). */
    public static function slugMap(string $lang): array
    {
        $map = [];
        foreach (self::all() as $k => $p) if (self::isLive($p) && $p['has_url'] && isset($p['slugs'][$lang])) $map[$p['slugs'][$lang]] = $k;
        foreach (self::all() as $k => $p) if (self::isLive($p) && $p['has_url'] && !isset($p['slugs'][$lang])) $map[$p['slugs']['en'] ?? ''] ??= $k;
        return $map;
    }

    public static function reserved(): array
    {
        $r = ['admin', 'api', 'assets', 'media', 'src', 'storage', 'config', 'database', 'templates', 'vendor', 'index', 'page', 'sitemap', 'sitemap-xml', 'robots', 'set-lang', 'node-modules'];
        foreach (Languages::all() as $l) if ($l['prefix'] !== '') $r[] = rtrim($l['prefix'], '/');
        return $r;
    }

    /** Returns an error message, or null when the slug can be used for this page in this language. */
    public static function slugError(string $key, string $lang, string $slug): ?string
    {
        if ($slug === '') return $key === 'home' ? null : 'Only the home page may have an empty address.';
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/', $slug)) return 'Use lower-case letters, digits and hyphens only.';
        if (in_array($slug, self::reserved(), true)) return "\"$slug\" is reserved by the system.";
        foreach (self::all() as $k => $p) {
            if ($k !== $key && isset($p['slugs'][$lang]) && $p['slugs'][$lang] === $slug && $p['status'] !== 'archived') return "\"$slug\" is already used by the page \"{$p['label']}\".";
        }
        return null;
    }

    // ---- documents ------------------------------------------------------------------------------

    public static function emptyDocument(): array { return ['schema' => 1, 'meta' => [], 'blocks' => []]; }

    public static function document(string $key, string $which = 'published'): ?array
    {
        $p = self::get($key); if (!$p) return null;
        $id = $which === 'draft' ? ($p['draft_version_id'] ?: $p['published_version_id']) : $p['published_version_id'];
        if (!$id) return $which === 'draft' ? self::emptyDocument() : null;
        $v = Db::one('SELECT content FROM page_versions WHERE id = ?', [$id]);
        return $v ? Util::unjson($v['content']) : null;
    }

    public static function hasUnpublishedChanges(array $p): bool
    {
        if (!$p['draft_version_id']) return false;
        if (!$p['published_version_id']) return true;
        $h = Db::all('SELECT id, hash FROM page_versions WHERE id IN (?, ?)', [$p['draft_version_id'], $p['published_version_id']]);
        $m = array_column($h, 'hash', 'id');
        return ($m[$p['draft_version_id']] ?? 1) !== ($m[$p['published_version_id']] ?? 2);
    }

    public static function create(string $key, string $label, array $slugs, ?array $doc = null, string $status = 'draft', bool $system = false, bool $hasUrl = true, bool $noindex = true, ?int $userId = null): int
    {
        if (!preg_match('/^[a-z0-9_]{1,40}$/', $key)) throw new \InvalidArgumentException('Invalid page key.');
        return Db::tx(function () use ($key, $label, $slugs, $doc, $status, $system, $hasUrl, $noindex, $userId) {
            $now = Util::now();
            Db::run('INSERT INTO pages (key,label,status,noindex,is_system,has_url,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)', [$key, $label, 'draft', (int) $noindex, (int) $system, (int) $hasUrl, $now, $now]);
            $id = Db::insertId();
            if ($hasUrl) foreach ($slugs as $lang => $slug) Db::run('INSERT INTO page_slugs (page_id,lang,slug) VALUES (?,?,?)', [$id, $lang, $slug]);
            self::reset();
            [$norm] = Validator::normalise($doc ?? self::emptyDocument());
            $vid = self::insertVersion($id, 'draft', $norm, $userId, 'Created');
            Db::run('UPDATE pages SET draft_version_id = ? WHERE id = ?', [$vid, $id]);
            if ($status === 'published') {
                $pv = self::insertVersion($id, 'published', $norm, $userId, 'Created');
                Db::run('UPDATE pages SET published_version_id = ?, status = ? WHERE id = ?', [$pv, 'published', $id]);
            }
            self::reset();
            return $id;
        });
    }

    private static function insertVersion(int $pageId, string $kind, array $doc, ?int $userId, ?string $note): int
    {
        $json = Util::json($doc);
        Db::run('INSERT INTO page_versions (page_id,user_id,kind,note,hash,content,created_at) VALUES (?,?,?,?,?,?,?)', [$pageId, $userId, $kind, $note, hash('sha256', $json), $json, Util::now()]);
        return Db::insertId();
    }

    /**
     * Autosave / save the draft. $expectedRevision is the revision the editor loaded; a different
     * value means someone else saved first (optimistic concurrency): nothing is written.
     * @return array{ok:bool, revision?:int, errors?:array, conflict?:bool, changed?:bool}
     */
    public static function saveDraft(string $key, array $doc, ?int $userId, int $expectedRevision): array
    {
        $p = self::get($key); if (!$p) return ['ok' => false, 'errors' => ['Unknown page.']];
        [$norm, $errors] = Validator::normalise($doc);
        if ($errors) return ['ok' => false, 'errors' => $errors];
        return Db::tx(function () use ($p, $norm, $userId, $expectedRevision) {
            $cur = Db::one('SELECT revision, draft_version_id FROM pages WHERE id = ?', [$p['id']]);
            if ((int) $cur['revision'] !== $expectedRevision) return ['ok' => false, 'conflict' => true, 'revision' => (int) $cur['revision'], 'errors' => ['Someone else saved this page first. Reload it.']];
            $json = Util::json($norm); $hash = hash('sha256', $json);
            $draft = $cur['draft_version_id'] ? Db::one('SELECT id, hash, kind FROM page_versions WHERE id = ?', [$cur['draft_version_id']]) : null;
            if ($draft && $draft['hash'] === $hash) return ['ok' => true, 'changed' => false, 'revision' => (int) $cur['revision']];
            if ($draft && $draft['kind'] === 'draft') {      // the draft is one mutable row
                Db::run('UPDATE page_versions SET content=?, hash=?, user_id=?, created_at=? WHERE id=?', [$json, $hash, $userId, Util::now(), $draft['id']]);
                $vid = (int) $draft['id'];
            } else {
                $vid = self::insertVersion((int) $p['id'], 'draft', $norm, $userId, null);
            }
            Db::run('UPDATE pages SET draft_version_id=?, revision=revision+1, updated_at=? WHERE id=?', [$vid, Util::now(), $p['id']]);
            self::reset();
            return ['ok' => true, 'changed' => true, 'revision' => (int) $cur['revision'] + 1];
        });
    }

    /** Make the draft the live version. Rebuilding the site is the caller's job. */
    public static function publish(string $key, ?int $userId, ?string $note = null): array
    {
        $p = self::get($key); if (!$p) return ['ok' => false, 'errors' => ['Unknown page.']];
        $doc = self::document($key, 'draft');
        [$norm, $errors] = Validator::normalise($doc ?? self::emptyDocument());
        if ($errors) return ['ok' => false, 'errors' => $errors];
        return Db::tx(function () use ($p, $norm, $userId, $note) {
            $hash = hash('sha256', Util::json($norm));
            $pub = $p['published_version_id'] ? Db::one('SELECT hash FROM page_versions WHERE id = ?', [$p['published_version_id']]) : null;
            $vid = $p['published_version_id'];
            if (!$pub || $pub['hash'] !== $hash) $vid = self::insertVersion((int) $p['id'], 'published', $norm, $userId, $note);
            Db::run('UPDATE pages SET published_version_id=?, status=?, updated_at=?, revision=revision+1 WHERE id=?', [$vid, 'published', Util::now(), $p['id']]);
            self::prune((int) $p['id']);
            self::reset();
            return ['ok' => true, 'version' => (int) $vid];
        });
    }

    public static function versions(string $key): array
    {
        $p = self::get($key); if (!$p) return [];
        return Db::all("SELECT v.id, v.kind, v.note, v.hash, v.created_at, u.name AS author FROM page_versions v LEFT JOIN users u ON u.id = v.user_id WHERE v.page_id = ? AND v.kind <> 'draft' ORDER BY v.id DESC", [$p['id']]);
    }

    /** Put an older version into the draft. The draft it replaces is kept first as a restore point. */
    public static function restore(string $key, int $versionId, ?int $userId): array
    {
        $p = self::get($key); if (!$p) return ['ok' => false, 'errors' => ['Unknown page.']];
        $v = Db::one('SELECT * FROM page_versions WHERE id = ? AND page_id = ?', [$versionId, $p['id']]);
        if (!$v) return ['ok' => false, 'errors' => ['Unknown version.']];
        return Db::tx(function () use ($p, $v, $userId) {
            $cur = self::document($p['key'], 'draft');
            if ($cur && Util::json($cur) !== Util::json(Util::unjson($v['content']))) self::insertVersion((int) $p['id'], 'restore-point', $cur, $userId, 'Before restore of version #' . $v['id']);
            $draft = $p['draft_version_id'] ? Db::one('SELECT id, kind FROM page_versions WHERE id = ?', [$p['draft_version_id']]) : null;
            if ($draft && $draft['kind'] === 'draft') {
                Db::run('UPDATE page_versions SET content=?, hash=?, user_id=?, created_at=? WHERE id=?', [$v['content'], $v['hash'], $userId, Util::now(), $draft['id']]);
                $vid = (int) $draft['id'];
            } else { $vid = self::insertVersion((int) $p['id'], 'draft', Util::unjson($v['content']), $userId, 'Restored #' . $v['id']); }
            Db::run('UPDATE pages SET draft_version_id=?, revision=revision+1, updated_at=? WHERE id=?', [$vid, Util::now(), $p['id']]);
            self::reset();
            return ['ok' => true];
        });
    }

    /** Keep the newest N versions always, and anything younger than the retention window. */
    private static function prune(int $pageId): void
    {
        $days = (int) \Enwires\Config::get('retention_days', 365);
        $keep = (int) \Enwires\Config::get('retention_min_keep', 10);
        $cut = gmdate('Y-m-d H:i:s', time() - $days * 86400);
        Db::run("DELETE FROM page_versions WHERE page_id = ? AND kind <> 'draft' AND created_at < ?
                 AND id NOT IN (SELECT id FROM page_versions WHERE page_id = ? AND kind <> 'draft' ORDER BY id DESC LIMIT $keep)
                 AND id NOT IN (SELECT COALESCE(published_version_id,0) FROM pages WHERE id = ?)", [$pageId, $cut, $pageId, $pageId]);
    }

    public static function setSlugs(string $key, array $slugs): array
    {
        $p = self::get($key); if (!$p) return ['Unknown page.'];
        $errors = [];
        foreach ($slugs as $lang => $slug) { if ($e = self::slugError($key, (string) $lang, (string) $slug)) $errors[] = "$lang: $e"; }
        if ($errors) return $errors;
        $changed = [];
        Db::tx(function () use ($p, $slugs, &$changed) {
            foreach ($slugs as $lang => $slug) {
                $old = $p['slugs'][$lang] ?? null;
                if ($slug === '' && $p['key'] !== 'home') { Db::run('DELETE FROM page_slugs WHERE page_id=? AND lang=?', [$p['id'], $lang]); continue; }
                Db::run('INSERT INTO page_slugs (page_id,lang,slug) VALUES (?,?,?) ON CONFLICT(page_id,lang) DO UPDATE SET slug=excluded.slug', [$p['id'], $lang, $slug]);
                Db::run('DELETE FROM redirects WHERE is_auto = 1 AND lower(from_path) = ? AND (lang = ? OR lang IS NULL)', [strtolower($slug), $lang]);   // the new address must not be shadowed by an old automatic redirect
                if ($old !== null && $old !== $slug && $old !== '' && self::isLive($p)) $changed[] = [$old, $lang];
            }
        });
        self::reset();
        foreach ($changed as [$old, $lang]) Redirects::addAuto($old, $lang, $p['key']);   // after the cache is fresh: the old address now belongs to no live page
        self::reset();
        return [];
    }

    public static function setStatus(string $key, string $status): void
    {
        Db::run('UPDATE pages SET status = ?, updated_at = ? WHERE key = ?', [$status, Util::now(), $key]);
        self::reset();
    }
    public static function setNoindex(string $key, bool $v): void { Db::run('UPDATE pages SET noindex=?, updated_at=? WHERE key=?', [(int) $v, Util::now(), $key]); self::reset(); }

    /** Pages (key => label) whose live content links to the given page key: used before archiving. */
    public static function linkedFrom(string $key): array
    {
        $out = [];
        foreach (self::all() as $k => $p) {
            if ($k === $key || !$p['published_version_id']) continue;
            $v = Db::one('SELECT content FROM page_versions WHERE id = ?', [$p['published_version_id']]);
            if ($v && str_contains((string) $v['content'], '"page:' . $key . '"')) $out[$k] = $p['label'];
        }
        $nav = \Enwires\Settings::site();
        if (in_array($key, array_merge($nav['nav'], $nav['footer_nav']), true)) $out['(menu)'] = 'Header or footer menu';
        return $out;
    }
}
