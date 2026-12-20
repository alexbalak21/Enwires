<?php
declare(strict_types=1);
namespace Enwires\Http;

use Enwires\{Config, Db, Languages, Settings, Util};
use Enwires\Content\Resolver;
use Enwires\Render\Urls;
use Enwires\Service\Pages;

/** Public contact form endpoints: GET /api/contact/token and POST /api/contact. */
final class ContactApi
{
    private const MIN_SECONDS = 3;
    private const MAX_AGE = 7200;
    private const RATE_MAX = 5;
    private const RATE_WINDOW = 600;

    public static function dispatch(string $path): void
    {
        if ($path === '/api/contact/token' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') Response::json(['token' => self::issueToken()]);
        if ($path === '/api/contact' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') self::submit();
        Response::json(['ok' => false, 'error' => 'Not found'], 404);
    }

    public static function issueToken(?int $at = null): string
    {
        $ts = (string) ($at ?? time());
        return $ts . '.' . hash_hmac('sha256', 'contact|' . $ts, Util::secret());
    }
    public static function tokenOk(string $t, ?int $now = null): bool
    {
        if (!preg_match('/^(\d{9,11})\.([a-f0-9]{64})$/', $t, $m)) return false;
        if (!hash_equals(hash_hmac('sha256', 'contact|' . $m[1], Util::secret()), $m[2])) return false;
        $age = ($now ?? time()) - (int) $m[1];
        return $age >= self::MIN_SECONDS && $age <= self::MAX_AGE;
    }

    private static function originOk(): bool
    {
        $o = $_SERVER['HTTP_ORIGIN'] ?? ''; if ($o === '') { $o = $_SERVER['HTTP_REFERER'] ?? ''; if ($o === '') return true; }
        $h = (string) parse_url($o, PHP_URL_HOST);
        $mine = strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
        return strtolower($h) === $mine;
    }

    private static function rateLimited(): bool
    {
        $bucket = 'contact:' . Util::ipHash();
        Db::run('DELETE FROM rate_limits WHERE at < ?', [time() - self::RATE_WINDOW]);
        $n = (int) Db::one('SELECT COUNT(*) c FROM rate_limits WHERE bucket = ?', [$bucket])['c'];
        if ($n >= self::RATE_MAX) return true;
        Db::run('INSERT INTO rate_limits (bucket, at) VALUES (?, ?)', [$bucket, time()]);
        return false;
    }

    private static function submit(): never
    {
        $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        $pageKey = (string) ($_POST['page'] ?? 'contact');
        $lang = (string) ($_POST['lang'] ?? 'en'); if (!Languages::get($lang)) $lang = 'en';
        $page = Pages::get($pageKey);
        if (!$page || !Pages::isLive($page) || !$page['has_url']) { $pageKey = 'contact'; $page = Pages::get('contact'); }
        $back = $page ? Urls::path($pageKey, $lang) : Urls::home($lang);
        $f = self::formTexts($pageKey, $lang);

        $finish = function (bool $ok, array $codes) use ($wantsJson, $back, $f): never {
            if ($wantsJson) {
                Response::json($ok ? ['ok' => true, 'message' => $f['success']] : ['ok' => false, 'errors' => $codes, 'messages' => array_map(fn($c) => $f['error_' . $c] ?? '', $codes)], $ok ? 200 : 422);
            }
            Response::redirect($back . ($ok ? '?sent=1' : '?err=' . implode(',', $codes)) . '#form', 303);
        };

        if (!self::originOk()) Response::json(['ok' => false, 'error' => 'Forbidden'], 403);
        if (!empty($_POST['website'])) $finish(true, []);                       // honeypot: pretend it worked
        $token = (string) ($_POST['token'] ?? '');
        if ($token !== '' && !self::tokenOk($token)) $finish(false, ['rate']);   // too fast, expired or forged
        if (self::rateLimited()) $finish(false, ['rate']);

        $v = []; foreach (['name', 'email', 'phone', 'subject', 'message'] as $k) $v[$k] = trim((string) ($_POST[$k] ?? ''));
        $v['name'] = mb_substr($v['name'], 0, 200); $v['email'] = mb_substr($v['email'], 0, 254); $v['phone'] = mb_substr($v['phone'], 0, 60);
        $v['subject'] = mb_substr($v['subject'], 0, 200); $v['message'] = mb_substr($v['message'], 0, 10000);
        $errors = [];
        if ($v['name'] === '') $errors[] = 'name';
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $v['email'])) $errors[] = 'email';
        if ($v['message'] === '') $errors[] = 'message';
        if ($errors) $finish(false, $errors);

        // Store first, then email: a failed mail never loses a message.
        Db::run('INSERT INTO inbox (page_key,lang,name,email,phone,subject,message,ip_hash,mail_status,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$pageKey, $lang, $v['name'], $v['email'], $v['phone'], $v['subject'], $v['message'], Util::ipHash(), 'pending', Util::now()]);
        $id = Db::insertId();
        $status = \Enwires\Service\Mailer::sendContact($v, $lang) ? 'sent' : 'failed';
        Db::run('UPDATE inbox SET mail_status = ? WHERE id = ?', [$status, $id]);
        $finish(true, []);
    }

    /** Texts of the contact-form block of a page, in a language (for messages in JSON replies). */
    private static function formTexts(string $pageKey, string $lang): array
    {
        $doc = Pages::document($pageKey, 'published') ?? [];
        foreach ($doc['blocks'] ?? [] as $b) if (($b['type'] ?? '') === 'contact-form') return Resolver::fields($b, $lang);
        return ['success' => 'Thank you.'];
    }
}
