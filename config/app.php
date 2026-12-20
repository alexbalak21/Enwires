<?php
// Application config. Override with environment variables (ENW_*), never commit secrets.
$root = dirname(__DIR__);
return [
    'root'         => $root,
    'public_dir'   => $root . '/public',
    'storage_dir'  => getenv('ENW_STORAGE') ?: $root . '/storage',
    'db_path'      => getenv('ENW_DB') ?: $root . '/storage/app.sqlite',
    // One canonical host. 301 the other one in the web server config.
    'site_url'     => rtrim(getenv('ENW_SITE_URL') ?: 'https://enwires.com', '/'),
    'site_name'    => 'ENWIRES',
    'debug'        => getenv('ENW_DEBUG') === '1',
    'secure_cookie'=> getenv('ENW_INSECURE_COOKIE') !== '1',   // set ENW_INSECURE_COOKIE=1 for plain-http local dev
    'retention_days' => 365,
    'retention_min_keep' => 10,
];
