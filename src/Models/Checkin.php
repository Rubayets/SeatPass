<?php

declare(strict_types=1);

namespace SeatPass\Models;

use PDO;

/**
 * Data-access layer for door check-ins, event rosters, and dashboard aggregates.
 */
final class Checkin
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findTicketById(int $ticketId): ?array
    {
        $sql = '
            SELECT
                t.id AS ticket_id,
                t.event_id,
                t.user_id,
                t.ticket_code,
                t.status AS ticket_status,
                e.organiser_id,
                e.title AS event_title,
                u.name AS attendee_name,
                u.email AS attendee_email,
                c.id AS checkin_id,
                c.checked_in_at
            FROM tickets t
            INNER JOIN events e ON e.id = t.event_id
            INNER JOIN users u ON u.id = t.user_id
            LEFT JOIN checkins c ON c.ticket_id = t.id
            WHERE t.id = ?
            LIMIT 1
        ';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$ticketId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findTicketByCode(string $ticketCode, ?int $eventId = null): ?array
    {
        $normalizedCode = strtoupper(trim($ticketCode));
        $sql = '
            SELECT
                t.id AS ticket_id,
                t.event_id,
                t.user_id,
                t.ticket_code,
                t.status AS ticket_status,
                e.organiser_id,
                e.title AS event_title,
                u.name AS attendee_name,
                u.email AS attendee_email,
                c.id AS checkin_id,
                c.checked_in_at
            FROM tickets t
            INNER JOIN events e ON e.id = t.event_id
            INNER JOIN users u ON u.id = t.user_id
            LEFT JOIN checkins c ON c.ticket_id = t.id
            WHERE UPPER(t.ticket_code) = ?
        ';
        $params = [$normalizedCode];

        if ($eventId !== null) {
            $sql .= ' AND t.event_id = ?';
            $params[] = $eventId;
        }

        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTicketId(int $ticketId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM checkins WHERE ticket_id = ? LIMIT 1');
        $stmt->execute([$ticketId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function create(int $ticketId, int $checkedInBy, string $now): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO checkins (ticket_id, checked_in_by, checked_in_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([$ticketId, $checkedInBy, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function countCheckedInForEvent(int $eventId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM checkins c
             INNER JOIN tickets t ON t.id = c.ticket_id
             WHERE t.event_id = ? AND t.status = 'confirmed'"
        );
        $stmt->execute([$eventId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Returns confirmed attendees for an event, optionally filtered by attendee name or ticket code.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getConfirmedRosterForEvent(int $eventId, string $search = ''): array
    {
        $sql = "
            SELECT
                t.id AS ticket_id,
                t.ticket_code,
                t.status AS ticket_status,
                t.confirmed_at,
                u.name AS attendee_name,
                u.email AS attendee_email,
                c.checked_in_at
            FROM tickets t
            INNER JOIN users u ON u.id = t.user_id
            LEFT JOIN checkins c ON c.ticket_id = t.id
            WHERE t.event_id = ? AND t.status = 'confirmed'
        ";
        $params = [$eventId];

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $sql .= ' AND (u.name LIKE ? OR t.ticket_code LIKE ?)';
            $like = '%' . $trimmed . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= ' ORDER BY CASE WHEN c.checked_in_at IS NULL THEN 0 ELSE 1 END, u.name ASC, t.id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Returns waitlisted attendees for an event in FIFO order.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getWaitlistRosterForEvent(int $eventId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                t.id AS ticket_id,
                t.created_at AS waitlisted_at,
                u.name AS attendee_name,
                u.email AS attendee_email
             FROM tickets t
             INNER JOIN users u ON u.id = t.user_id
             WHERE t.event_id = ? AND t.status = 'waitlisted'
             ORDER BY t.created_at ASC, t.id ASC"
        );
        $stmt->execute([$eventId]);

        return $stmt->fetchAll();
    }

    /**
     * Returns aggregate dashboard totals and per-event breakdown (scoped by organiser when non-null).
     *
     * @return array{
     *     totals: array{total_events: int, open_events: int, confirmed_tickets: int, waitlisted_attendees: int, total_checkins: int},
     *     events: array<int, array<string, mixed>>
     * }
     */
    public function getDashboardSummary(?int $organiserId = null): array
    {
        $sql = "
            SELECT
                e.id,
                e.title,
                e.category,
                e.venue,
                e.event_date,
                e.event_time,
                e.seat_limit,
                e.status,
                u.name AS organiser_name,
                (SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id AND t.status = 'confirmed') AS confirmed_count,
                (SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id AND t.status = 'waitlisted') AS waitlisted_count,
                (SELECT COUNT(*) FROM checkins c INNER JOIN tickets t2 ON t2.id = c.ticket_id WHERE t2.event_id = e.id AND t2.status = 'confirmed') AS checked_in_count
            FROM events e
            INNER JOIN users u ON u.id = e.organiser_id
        ";
        $params = [];

        if ($organiserId !== null) {
            $sql .= ' WHERE e.organiser_id = ?';
            $params[] = $organiserId;
        }

        $sql .= ' ORDER BY e.event_date DESC, e.event_time DESC, e.id DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $events = $stmt->fetchAll();

        $totals = [
            'total_events' => count($events),
            'open_events' => 0,
            'confirmed_tickets' => 0,
            'waitlisted_attendees' => 0,
            'total_checkins' => 0,
        ];

        foreach ($events as $event) {
            if ($event['status'] === 'open') {
                $totals['open_events']++;
            }
            $totals['confirmed_tickets'] += (int) $event['confirmed_count'];
            $totals['waitlisted_attendees'] += (int) $event['waitlisted_count'];
            $totals['total_checkins'] += (int) $event['checked_in_count'];
        }

        return [
            'totals' => $totals,
            'events' => $events,
        ];
    }
}
