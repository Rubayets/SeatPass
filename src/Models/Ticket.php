<?php

declare(strict_types=1);

namespace SeatPass\Models;

use PDO;

/**
 * Data-access layer for tickets and FIFO waitlist lookups using prepared statements.
 */
final class Ticket
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $sql = '
            SELECT t.*, e.title AS event_title, e.event_date, e.event_time, e.venue, e.status AS event_status
            FROM tickets t
            INNER JOIN events e ON e.id = t.event_id
            WHERE t.id = ?
            LIMIT 1
        ';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Returns the user's active (confirmed or waitlisted) ticket for an event, if any.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveForUserAndEvent(int $userId, int $eventId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM tickets
             WHERE user_id = ? AND event_id = ? AND status IN ('confirmed', 'waitlisted')
             LIMIT 1"
        );
        $stmt->execute([$userId, $eventId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function countConfirmedForEvent(int $eventId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM tickets WHERE event_id = ? AND status = 'confirmed'"
        );
        $stmt->execute([$eventId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Lists all tickets for a user with event info, check-in status, and FIFO waitlist position.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listByUser(int $userId): array
    {
        $sql = "
            SELECT
                t.*,
                e.title AS event_title,
                e.category AS event_category,
                e.venue AS event_venue,
                e.event_date,
                e.event_time,
                e.status AS event_status,
                c.checked_in_at,
                CASE
                    WHEN t.status = 'waitlisted' THEN (
                        SELECT COUNT(*)
                        FROM tickets w
                        WHERE w.event_id = t.event_id
                          AND w.status = 'waitlisted'
                          AND (w.created_at < t.created_at OR (w.created_at = t.created_at AND w.id <= t.id))
                    )
                    ELSE NULL
                END AS waitlist_position
            FROM tickets t
            INNER JOIN events e ON e.id = t.event_id
            LEFT JOIN checkins c ON c.ticket_id = t.id
            WHERE t.user_id = ?
            ORDER BY
                CASE t.status WHEN 'confirmed' THEN 1 WHEN 'waitlisted' THEN 2 ELSE 3 END,
                e.event_date ASC,
                e.event_time ASC,
                t.id DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /**
     * Returns the earliest waitlisted ticket for an event (FIFO order).
     *
     * @return array<string, mixed>|null
     */
    public function findNextWaitlisted(int $eventId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM tickets
             WHERE event_id = ? AND status = 'waitlisted'
             ORDER BY created_at ASC, id ASC
             LIMIT 1"
        );
        $stmt->execute([$eventId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function createConfirmed(int $eventId, int $userId, string $ticketCode, string $now): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO tickets (event_id, user_id, ticket_code, status, created_at, confirmed_at)
             VALUES (?, ?, ?, 'confirmed', ?, ?)"
        );
        $stmt->execute([$eventId, $userId, $ticketCode, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createWaitlisted(int $eventId, int $userId, string $now): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO tickets (event_id, user_id, ticket_code, status, created_at, confirmed_at)
             VALUES (?, ?, NULL, 'waitlisted', ?, NULL)"
        );
        $stmt->execute([$eventId, $userId, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function promoteToConfirmed(int $ticketId, string $ticketCode, string $now): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tickets
             SET status = 'confirmed', ticket_code = ?, confirmed_at = ?
             WHERE id = ?"
        );
        $stmt->execute([$ticketCode, $now, $ticketId]);
    }

    public function markCancelled(int $ticketId, string $now): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tickets
             SET status = 'cancelled', cancelled_at = ?
             WHERE id = ?"
        );
        $stmt->execute([$now, $ticketId]);
    }

    public function ticketCodeExists(string $ticketCode): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM tickets WHERE ticket_code = ? LIMIT 1');
        $stmt->execute([$ticketCode]);

        return $stmt->fetchColumn() !== false;
    }
}
