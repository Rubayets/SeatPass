<?php

declare(strict_types=1);

// Router for PHP built-in development server:
// php -S localhost:8000 -t public public/router.php
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$normalized = '/' . ltrim($uriPath, '/');

// Block dotfiles and internal partials from direct HTTP access
if (preg_match('#(^|/)\.#', $normalized) === 1 || str_starts_with($normalized, '/partials/')) {
    require __DIR__ . DIRECTORY_SEPARATOR . '404.php';
    return true;
}

$fullPath = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $normalized);

if ($normalized !== '/' && is_file($fullPath)) {
    return false;
}

if ($normalized === '/') {
    require __DIR__ . DIRECTORY_SEPARATOR . 'index.php';
    return true;
}

require __DIR__ . DIRECTORY_SEPARATOR . '404.php';
return true;
