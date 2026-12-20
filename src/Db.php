<?php
declare(strict_types=1);
namespace Enwires;

use PDO;

final class Db
{
    private static ?PDO $pdo = null;

    public static function reset(): void { self::$pdo = null; }

    public static function pdo(): PDO
    {
        if (self::$pdo) return self::$pdo;
        $path = (string) Config::get('db_path');
        if ($path !== ':memory:' && !is_dir(dirname($path))) mkdir(dirname($path), 0770, true);
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        if ($path !== ':memory:') $pdo->exec('PRAGMA journal_mode = WAL');
        return self::$pdo = $pdo;
    }

    /** Run every database/migrations/*.sql not yet applied. Returns the names applied. */
    public static function migrate(): array
    {
        $pdo = self::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name TEXT PRIMARY KEY, applied_at TEXT NOT NULL)');
        $done = $pdo->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        $applied = [];
        $files = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
        sort($files);
        foreach ($files as $f) {
            $name = basename($f);
            if (in_array($name, $done, true)) continue;
            $pdo->beginTransaction();
            try {
                $pdo->exec((string) file_get_contents($f));
                $pdo->prepare('INSERT INTO migrations (name, applied_at) VALUES (?, ?)')->execute([$name, Util::now()]);
                $pdo->commit();
            } catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
            $applied[] = $name;
        }
        return $applied;
    }

    public static function all(string $sql, array $args = []): array
    { $st = self::pdo()->prepare($sql); $st->execute($args); return $st->fetchAll(); }

    public static function one(string $sql, array $args = []): ?array
    { $st = self::pdo()->prepare($sql); $st->execute($args); $r = $st->fetch(); return $r === false ? null : $r; }

    public static function run(string $sql, array $args = []): int
    { $st = self::pdo()->prepare($sql); $st->execute($args); return $st->rowCount(); }

    public static function insertId(): int { return (int) self::pdo()->lastInsertId(); }

    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) return $fn();
        $pdo->beginTransaction();
        try { $r = $fn(); $pdo->commit(); return $r; }
        catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
    }
}
