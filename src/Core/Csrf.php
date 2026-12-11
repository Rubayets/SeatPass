<?php

declare(strict_types=1);

namespace SeatPass\Core;

/**
 * Generates and verifies per-session CSRF tokens for forms and fetch requests.
 */
final class Csrf
{
    private const SESSION_KEY = 'csrf_token';

    /**
     * Returns the current session CSRF token, generating one if absent.
     */
    public static function token(): string
    {
        Session::start();
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * Returns a hidden HTML input element containing the CSRF token.
     */
    public static function input(): string
    {
        $escaped = View::e(self::token());
        return '<input type="hidden" name="csrf_token" value="' . $escaped . '">';
    }

    /**
     * Validates a submitted token against the session token in constant time.
     */
    public static function validate(?string $submittedToken): bool
    {
        Session::start();
        $sessionToken = $_SESSION[self::SESSION_KEY] ?? null;

        if (!is_string($sessionToken) || !is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        return hash_equals($sessionToken, $submittedToken);
    }

    /**
     * Extracts token from POST body or X-CSRF-Token header and validates it.
     */
    public static function verifyRequest(): bool
    {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        return self::validate(is_string($token) ? $token : null);
    }
}
