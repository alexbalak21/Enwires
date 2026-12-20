<?php
declare(strict_types=1);
namespace Enwires;

final class Config
{
    private static ?array $data = null;
    public static function all(): array { return self::$data ??= require dirname(__DIR__) . '/config/app.php'; }
    public static function get(string $key, mixed $default = null): mixed { return self::all()[$key] ?? $default; }
    /** For tests: replace the config. */
    public static function override(array $values): void { self::$data = array_merge(self::all(), $values); }
    public static function reset(): void { self::$data = null; Db::reset(); }
}
