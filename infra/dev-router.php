<?php
// Local development: ENW_INSECURE_COOKIE=1 php -S 127.0.0.1:8080 -t public infra/dev-router.php
// Mimics public/.htaccess (the built-in PHP server ignores it).
$root = dirname(__DIR__) . '/public';
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$qs = $_SERVER['QUERY_STRING'] ?? '';
$forcePhp = !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true) || preg_match('/(^|&)(sent|err)=/', $qs);
if (preg_match('#^/_site(\.next|\.old)?(/|$)#', $path)) { http_response_code(404); return true; }
if (!$forcePhp) {
    $file = null;
    if ($path === '/') $file = '/_site/index.html';
    elseif (preg_match('#^/[a-z]{2}/$#', $path)) $file = '/_site' . $path . 'index.html';
    elseif (preg_match('#^/[a-z0-9][a-z0-9/_-]*$#', $path)) $file = '/_site' . $path . '.html';
    if ($file && is_file($root . $file)) { header('Content-Type: text/html; charset=utf-8'); readfile($root . $file); return true; }
}
if ($path !== '/' && is_file($root . $path) && !str_ends_with($path, '.php')) return false;   // real static file
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $root . '/index.php';
