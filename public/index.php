<?php
declare(strict_types=1);
// Front controller: admin, API, and the fallback for anything the web server could not serve as a static file.
require dirname(__DIR__) . '/src/bootstrap.php';
Enwires\Http\App::handle();
