<?php

declare(strict_types=1);

// Router for PHP built-in development server:
// php -S localhost:8000 -t public public/router.php
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$fullPath = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $uriPath);

if ($uriPath !== '/' && is_file($fullPath)) {
    return false;
}

if ($uriPath === '/' || $uriPath === '') {
    require __DIR__ . DIRECTORY_SEPARATOR . 'index.php';
    return true;
}

require __DIR__ . DIRECTORY_SEPARATOR . '404.php';
return true;
