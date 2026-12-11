<?php

declare(strict_types=1);

namespace SeatPass\Core;

/**
 * Role, authentication, and resource ownership enforcement helpers.
 */
final class Auth
{
    public static function check(): bool
    {
        return Session::getUser() !== null;
    }

    /**
     * @return array{id: int, name: string, email: string, role: string}|null
     */
    public static function user(): ?array
    {
        return Session::getUser();
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user !== null ? $user['id'] : null;
    }

    public static function role(): ?string
    {
        $user = self::user();
        return $user !== null ? $user['role'] : null;
    }

    public static function hasRole(string ...$roles): bool
    {
        $role = self::role();
        return $role !== null && in_array($role, $roles, true);
    }

    public static function isAdmin(): bool
    {
        return self::hasRole('admin');
    }

    public static function isOrganiserOrAdmin(): bool
    {
        return self::hasRole('organiser', 'admin');
    }

    /**
     * Requires an authenticated user, otherwise redirects to login.
     */
    public static function requireAuth(): void
    {
        if (self::check()) {
            return;
        }

        Session::flash('warning', 'Please log in to continue.');
        View::redirect('/login.php');
    }

    /**
     * Restricts pages like Login/Signup to guests only.
     */
    public static function requireGuest(): void
    {
        if (!self::check()) {
            return;
        }

        View::redirect('/index.php');
    }

    /**
     * Enforces that the current user holds one of the allowed roles.
     */
    public static function requireRole(string ...$roles): void
    {
        self::requireAuth();

        if (!self::hasRole(...$roles)) {
            View::abort(403, 'Access Denied', 'You do not have permission to access this page.');
        }
    }

    /**
     * Enforces resource ownership unless the current user is an administrator.
     */
    public static function requireOwnershipOrAdmin(int $ownerId): void
    {
        self::requireAuth();

        if (self::isAdmin()) {
            return;
        }

        if (self::id() !== $ownerId) {
            View::abort(403, 'Access Denied', 'You can only manage resources that you own.');
        }
    }
}
