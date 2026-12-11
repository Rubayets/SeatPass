<?php

declare(strict_types=1);

namespace SeatPass\Core;

/**
 * Output escaping, base-URL resolution, redirects, and error responses.
 */
final class View
{
    /**
     * Escapes output safely for HTML contexts to prevent XSS.
     */
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Detects the public base path so links work in php -S, VirtualHosts, and XAMPP subfolders.
     */
    public static function baseUrl(): string
    {
        $publicDir = str_replace('\\', '/', realpath(dirname(__DIR__, 2) . '/public') ?: '');
        $docRoot = str_replace('\\', '/', realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '');

        if ($publicDir !== '' && $docRoot !== '' && str_starts_with(strtolower($publicDir), strtolower($docRoot))) {
            $relative = substr($publicDir, strlen($docRoot));
            return rtrim($relative, '/');
        }

        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $dir = rtrim(dirname($scriptName), '/');
        return $dir === '/' ? '' : $dir;
    }

    /**
     * Builds an application URL relative to the public web root.
     */
    public static function url(string $path = '/'): string
    {
        $normalized = '/' . ltrim($path, '/');
        return self::baseUrl() . $normalized;
    }

    /**
     * Sends a Location header and exits immediately.
     */
    public static function redirect(string $path): never
    {
        header('Location: ' . self::url($path));
        exit;
    }

    /**
     * Terminates the request with a styled HTTP error page.
     */
    public static function abort(int $statusCode, string $title, string $message): never
    {
        http_response_code($statusCode);
        $pageTitle = $title . ' - SeatPass';
        $errorTitle = $title;
        $errorMessage = $message;
        $errorCode = $statusCode;

        require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'error.php';
        exit;
    }
}
