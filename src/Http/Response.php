<?php
declare(strict_types=1);
namespace Enwires\Http;

final class Response
{
    public static function headers(bool $admin = false): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        if ($admin) {
            header('X-Frame-Options: SAMEORIGIN');
            header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'self'; form-action 'self'; base-uri 'none'");
            header('Cache-Control: no-store');
            header('X-Robots-Tag: noindex, nofollow');
        }
    }
    public static function html(string $body, int $status = 200, array $extra = []): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        foreach ($extra as $h) header($h);
        echo $body; exit;
    }
    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
    }
    public static function redirect(string $to, int $code = 301): never
    {
        if (preg_match('/[\r\n]/', $to)) $to = '/';
        http_response_code($code); header('Location: ' . $to); exit;
    }
    public static function text(string $body, int $status, string $type = 'text/plain'): never
    {
        http_response_code($status); header("Content-Type: $type; charset=utf-8"); echo $body; exit;
    }
}
