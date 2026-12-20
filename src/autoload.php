<?php
declare(strict_types=1);
// Minimal PSR-4 autoloader (namespace Enwires\ => src/). No Composer needed at runtime.
spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Enwires\\', 8) !== 0) return;
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 8)) . '.php';
    if (is_file($file)) require $file;
});
