<?php
declare(strict_types=1);
namespace Enwires;

final class Util
{
    public static function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    public static function json(mixed $v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); }
    public static function unjson(?string $s): array { $d = json_decode((string) $s, true); return is_array($d) ? $d : []; }
    public static function now(): string { return gmdate('Y-m-d H:i:s'); }
    public static function token(int $bytes = 16): string { return bin2hex(random_bytes($bytes)); }
    public static function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
    public static function ipHash(): string { return substr(hash_hmac('sha256', self::ip(), self::secret()), 0, 32); }

    /** Application secret, created once in storage/ (outside the web root). */
    public static function secret(): string
    {
        $f = Config::get('storage_dir') . '/secret.key';
        if (!is_file($f)) {
            @mkdir(dirname($f), 0770, true);
            file_put_contents($f, bin2hex(random_bytes(32)), LOCK_EX);
            @chmod($f, 0600);
        }
        return trim((string) file_get_contents($f));
    }

    /** URL-safe slug: lower case, ascii letters digits and hyphens, no leading/trailing hyphen. */
    public static function slug(string $s): string
    {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false && $t !== '') $s = $t;
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        return trim($s, '-');
    }

    /** Write a file atomically (temp file in the same folder, then rename). */
    public static function writeAtomic(string $path, string $data): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new \RuntimeException("Cannot create $dir");
        $tmp = $path . '.' . self::token(4) . '.tmp';
        if (file_put_contents($tmp, $data) === false) throw new \RuntimeException("Cannot write $tmp");
        if (!rename($tmp, $path)) { @unlink($tmp); throw new \RuntimeException("Cannot rename to $path"); }
    }

    public static function rmTree(string $dir): void
    {
        if (!is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) { $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
        rmdir($dir);
    }
}
