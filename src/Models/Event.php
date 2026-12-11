<?php

declare(strict_types=1);

namespace SeatPass\Models;

use PDO;

/**
 * Data-access layer for the events table using prepared statements.
 */
final class Event
{
    public const DEFAULT_CATEGORIES = [
        'Workshop',
        'Tech Talk',
        'Club Meetup',
        'Hackathon',
        'Cultural',
        'Sports',
        'Other',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Finds a single event with organiser name, confirmed count, and waitlisted count.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $sql = "
            SELECT
                e.*,
                u.name AS organiser_name,
                (SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id AND t.status = 'confirmed') AS confirmed_count,
                (SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id AND t.status = 'waitlisted') AS waitlisted_count
            FROM events e
            INNER JOIN users u ON u.id = e.organiser_id
            WHERE e.id = ?
            LIMIT 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Lists upcoming open events with search, category, availability filters, and pagination.
     *
     * @param array<string, string> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function listPublicUpcoming(
        array $filters = [],
        int $page = 1,
        int $perPage = 10,
        ?string $today = null,
        ?string $nowTime = null
    ): array {
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $today = $today ?? date('Y-m-d');
        $nowTime = $nowTime ?? date('H:i:s');

        $where = ["e.status = 'open'", '(e.event_date > ? OR (e.event_date = ? AND e.event_time >= ?))'];
        $params = [$today, $today, $nowTime];

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $where[] = 'e.title LIKE ?';
            $params[] = '%' . $search . '%';
        }

        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '') {
            $where[] = 'e.category = ?';
            $params[] = $category;
        }

        $availability = (string) ($filters['availability'] ?? '');
        $confirmedSubquery = "(SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id AND t.status = 'confirmed')";
        if ($availability === 'available') {
            $where[] = "e.seat_limit > {$confirmedSubquery}";
        } elseif ($availability === 'waitlist') {
            $where[] = "e.seat_limit <= {$confirmedSubquery}";
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM events e WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $listSql = "
            SELECT
                e.*,
                u.name AS organiser_name,
                {$confirmedSubquery} AS confirmed_count
            FROM events e
            INNER JOIN users u ON u.id = e.organiser_id
            WHERE {$whereSql}
            ORDER BY e.event_date ASC, e.event_time ASC, e.id DESC
            LIMIT ? OFFSET ?
        ";

        $listStmt = $this->pdo->prepare($listSql);
        $index = 1;
        foreach ($params as $value) {
            $listStmt->bindValue($index++, $value, PDO::PARAM_STR);
        }
        $listStmt->bindValue($index++, $perPage, PDO::PARAM_INT);
        $listStmt->bindValue($index, $offset, PDO::PARAM_INT);
        $listStmt->execute();

        return [
            'items' => $listStmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Lists events for the management console (all events for admins, owned events for organisers).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForManagement(?int $organiserId = null): array
    {
        $sql = "
            SELECT
                e.*,
                u.name AS organiser_name,
                (SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id AND t.status = 'confirmed') AS confirmed_count,
                (SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id AND t.status = 'waitlisted') AS waitlisted_count
            FROM events e
            INNER JOIN users u ON u.id = e.organiser_id
        ";

        if ($organiserId !== null) {
            $sql .= ' WHERE e.organiser_id = ?';
        }
        $sql .= ' ORDER BY e.event_date DESC, e.event_time DESC, e.id DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($organiserId !== null ? [$organiserId] : []);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO events (organiser_id, title, category, venue, event_date, event_time, seat_limit, description, banner_path, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['organiser_id'],
            trim((string) $data['title']),
            trim((string) $data['category']),
            trim((string) $data['venue']),
            trim((string) $data['event_date']),
            $this->normalizeTime((string) $data['event_time']),
            (int) $data['seat_limit'],
            trim((string) $data['description']),
            $data['banner_path'] ?? null,
            $data['status'] ?? 'open',
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE events
             SET title = ?, category = ?, venue = ?, event_date = ?, event_time = ?, seat_limit = ?, description = ?, banner_path = ?
             WHERE id = ?'
        );
        $stmt->execute([
            trim((string) $data['title']),
            trim((string) $data['category']),
            trim((string) $data['venue']),
            trim((string) $data['event_date']),
            $this->normalizeTime((string) $data['event_time']),
            (int) $data['seat_limit'],
            trim((string) $data['description']),
            $data['banner_path'] ?? null,
            $id,
        ]);
    }

    public function setStatus(int $id, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE events SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
    }

    /**
     * Returns merged default and existing event categories.
     *
     * @return array<int, string>
     */
    public function getCategories(): array
    {
        $stmt = $this->pdo->query('SELECT DISTINCT category FROM events ORDER BY category ASC');
        $dbCategories = $stmt !== false ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        $merged = array_unique(array_merge(self::DEFAULT_CATEGORIES, array_map('strval', $dbCategories)));
        sort($merged);
        return array_values($merged);
    }

    private function normalizeTime(string $time): string
    {
        $trimmed = trim($time);
        return strlen($trimmed) === 5 ? $trimmed . ':00' : $trimmed;
    }
}
