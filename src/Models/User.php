<?php

declare(strict_types=1);

namespace SeatPass\Models;

use PDO;

/**
 * Data-access layer for the users table using PDO prepared statements.
 */
final class User
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, password_hash, role, created_at FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, password_hash, role, created_at FROM users WHERE email = ? LIMIT 1'
        );
        $stmt->execute([mb_strtolower(trim($email))]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function emailExists(string $email, ?int $excludeUserId = null): bool
    {
        $normalized = mb_strtolower(trim($email));

        if ($excludeUserId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1');
            $stmt->execute([$normalized, $excludeUserId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$normalized]);
        }

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $name, string $email, string $passwordHash, string $role = 'attendee'): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            trim($name),
            mb_strtolower(trim($email)),
            $passwordHash,
            $role,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateProfile(int $userId, string $name, string $email): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?');
        $stmt->execute([
            trim($name),
            mb_strtolower(trim($email)),
            $userId,
        ]);
    }

    public function updatePassword(int $userId, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->execute([$passwordHash, $userId]);
    }
}
