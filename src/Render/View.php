<?php
declare(strict_types=1);
namespace Enwires\Render;

/** Holds the context of the page being rendered so templates and helpers can read it. No other global state. */
final class View
{
    public static array $ctx = [];
    public static function ctx(string $k, mixed $d = null): mixed { return self::$ctx[$k] ?? $d; }

    /** Include a template with $vars in scope. */
    public static function render(string $template, array $vars = []): string
    {
        $file = dirname(__DIR__, 2) . '/templates/' . $template . '.php';
        if (!is_file($file)) throw new \RuntimeException("Template not found: $template");
        extract($vars, EXTR_SKIP);
        ob_start();
        try { include $file; } catch (\Throwable $e) { ob_end_clean(); throw $e; }
        return (string) ob_get_clean();
    }
}
