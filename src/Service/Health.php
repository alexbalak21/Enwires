<?php
declare(strict_types=1);
namespace Enwires\Service;

use Enwires\{Config, Db, Languages};
use Enwires\Render\SiteBuilder;

/** Small replacement for the 1,500-line system check. Returns [[ok, label, detail], ...]. */
final class Health
{
    public static function check(): array
    {
        $r = [];
        $r[] = [PHP_VERSION_ID >= 80300, 'PHP 8.3 or newer', PHP_VERSION];
        foreach (['pdo_sqlite', 'mbstring', 'dom', 'gd', 'fileinfo'] as $ext) $r[] = [extension_loaded($ext), "Extension $ext", ''];
        $public = (string) Config::get('public_dir'); $storage = (string) Config::get('storage_dir');
        foreach ([$storage, $public] as $d) $r[] = [is_dir($d) && is_writable($d), 'Writable: ' . basename($d), $d];
        $r[] = [!is_file($public . '/storage') && !is_file($public . '/app.sqlite') && !is_file($public . '/config/app.php'), 'No private files inside public/', ''];
        try { Db::one('SELECT 1'); $r[] = [true, 'Database reachable', basename((string) Config::get('db_path'))]; }
        catch (\Throwable $e) { $r[] = [false, 'Database reachable', $e->getMessage()]; return $r; }
        $r[] = [in_array('en', Languages::codes(), true), 'English enabled', ''];
        $home = Pages::get('home');
        $r[] = [$home && Pages::isLive($home), 'Home page published', ''];
        $run = SiteBuilder::lastRun();
        $good = SiteBuilder::lastGoodRun();
        $r[] = [$run && $run['status'] === 'ok', 'Last build succeeded', $run ? $run['started_at'] . ' UTC' : 'never built'];
        $r[] = [is_file($public . '/_site/index.html'), 'Compiled site present', ''];
        if ($good) $r[] = [substr($good['started_at'], 0, 4) === gmdate('Y'), 'Footer year is current', 'last good build ' . $good['started_at']];
        $r[] = [(int) Db::one('SELECT COUNT(*) c FROM users WHERE is_active = 1')['c'] > 0, 'At least one active user', ''];
        $r[] = [!Config::get('debug'), 'Debug mode off', ''];
        return $r;
    }
}
