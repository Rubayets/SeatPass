<?php

declare(strict_types=1);

namespace SeatPass\Core;

/**
 * Wraps PHP session lifecycle, authenticated user storage, and flash messages.
 */
final class Session
{
    private const USER_KEY = 'auth_user';
    private const FLASH_KEY = 'flash_messages';

    /**
     * Starts an HTTP session with secure cookie defaults if not already started.
     */
    public static function start(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    /**
     * Stores minimal user identity fields in session and regenerates session ID.
     *
     * @param array<string, mixed> $user
     */
    public static function loginUser(array $user): void
    {
        self::start();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION[self::USER_KEY] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];
    }

    /**
     * Returns the authenticated user payload or null when logged out.
     *
     * @return array{id: int, name: string, email: string, role: string}|null
     */
    public static function getUser(): ?array
    {
        self::start();
        return $_SESSION[self::USER_KEY] ?? null;
    }

    /**
     * Clears authentication state and regenerates session ID.
     */
    public static function logoutUser(): void
    {
        self::start();
        unset($_SESSION[self::USER_KEY]);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * Queues a one-time alert message for the next rendered page.
     */
    public static function flash(string $type, string $message): void
    {
        self::start();
        $_SESSION[self::FLASH_KEY][] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    /**
     * Retrieves and clears all queued flash messages.
     *
     * @return array<int, array{type: string, message: string}>
     */
    public static function consumeFlashes(): array
    {
        self::start();
        $flashes = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);
        return $flashes;
    }
}
