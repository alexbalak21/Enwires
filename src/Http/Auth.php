<?php
declare(strict_types=1);
namespace Enwires\Http;

use Enwires\{Config, Db, Util};

/** Admin sessions, login throttling and CSRF. Sessions are only ever started on admin and API routes. */
final class Auth
{
    private const IDLE = 7200;
    private const WINDOW = 900;          // 15 minutes
    private const MAX_PER_ACCOUNT = 5;
    private const MAX_PER_IP = 15;

    public static function hash(string $pw): string
    {
        return password_hash($pw, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        $dir = Config::get('storage_dir') . '/sessions';
        if (!is_dir($dir)) @mkdir($dir, 0770, true);
        if (is_dir($dir) && is_writable($dir)) session_save_path($dir);
        session_name('enw_admin');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => (bool) Config::get('secure_cookie')]);
        session_start();
        if (isset($_SESSION['uid'], $_SESSION['seen']) && time() - $_SESSION['seen'] > self::IDLE) self::logout();
        if (isset($_SESSION['uid'])) $_SESSION['seen'] = time();
    }

    public static function user(): ?array
    {
        self::start();
        if (empty($_SESSION['uid'])) return null;
        static $cache = [];
        $id = (int) $_SESSION['uid'];
        return $cache[$id] ??= Db::one('SELECT id,email,name,role FROM users WHERE id = ? AND is_active = 1', [$id]);
    }

    public static function isAdmin(): bool { return (self::user()['role'] ?? '') === 'admin'; }

    public static function locked(string $identifier): bool
    {
        $since = time() - self::WINDOW;
        $ip = Db::one('SELECT COUNT(*) c FROM login_attempts WHERE ip_hash = ? AND at > ?', [Util::ipHash(), $since])['c'];
        $acc = Db::one('SELECT COUNT(*) c FROM login_attempts WHERE identifier_hash = ? AND at > ?', [self::idHash($identifier), $since])['c'];
        return $ip >= self::MAX_PER_IP || $acc >= self::MAX_PER_ACCOUNT;
    }
    private static function idHash(string $id): string { return hash_hmac('sha256', strtolower(trim($id)), Util::secret()); }

    /** @return string|null an error message, or null on success */
    public static function attempt(string $email, string $password): ?string
    {
        self::start();
        if (self::locked($email)) return 'Too many attempts. Wait 15 minutes and try again.';
        $u = Db::one('SELECT * FROM users WHERE email = ? AND is_active = 1', [trim($email)]);
        // Always verify against something so timing does not reveal which accounts exist.
        $ok = password_verify($password, $u['password_hash'] ?? '$2y$10$usesomesillystringforsalt.0wGJmFi2ppkI1wYgz7dVhYJ4Y5Ebu');
        if (!$ok || !$u) {
            Db::run('INSERT INTO login_attempts (ip_hash,identifier_hash,at) VALUES (?,?,?)', [Util::ipHash(), self::idHash($email), time()]);
            Db::run('DELETE FROM login_attempts WHERE at < ?', [time() - 86400]);
            return 'Wrong email or password.';
        }
        if (password_needs_rehash($u['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
            Db::run('UPDATE users SET password_hash = ? WHERE id = ?', [self::hash($password), $u['id']]);
        }
        Db::run('DELETE FROM login_attempts WHERE identifier_hash = ?', [self::idHash($email)]);
        Db::run('UPDATE users SET last_login_at = ? WHERE id = ?', [Util::now(), $u['id']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $u['id']; $_SESSION['seen'] = time(); $_SESSION['csrf'] = Util::token(32);
        self::audit('login');
        return null;
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']); }
        session_destroy();
    }

    public static function csrf(): string
    {
        self::start();
        return $_SESSION['csrf'] ??= Util::token(32);
    }
    public static function csrfOk(): bool
    {
        self::start();
        $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        return is_string($sent) && $sent !== '' && hash_equals((string) ($_SESSION['csrf'] ?? ''), $sent);
    }

    public static function audit(string $action, ?string $entity = null, ?string $id = null, array $detail = []): void
    {
        Db::run('INSERT INTO audit_log (user_id,action,entity,entity_id,detail,ip_hash,at) VALUES (?,?,?,?,?,?,?)', [$_SESSION['uid'] ?? null, $action, $entity, $id, $detail ? Util::json($detail) : null, Util::ipHash(), Util::now()]);
    }
}
