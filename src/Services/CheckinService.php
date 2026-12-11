<?php

declare(strict_types=1);

namespace SeatPass\Services;

use DateTimeImmutable;
use PDO;
use PDOException;
use SeatPass\Models\Checkin;

/**
 * Enforces one-time check-in rules, ownership checks, and duplicate prevention.
 */
final class CheckinService
{
    public function __construct(private readonly Checkin $checkins)
    {
    }

    /**
     * Marks a confirmed ticket as checked in once by ticket ID or ticket code.
     *
     * @param array<string, mixed> $staffUser
     * @return array{
     *     ok: bool,
     *     already_checked_in: bool,
     *     ticket_id: ?int,
     *     ticket_code: ?string,
     *     attendee_name: ?string,
     *     checked_in_at: ?string,
     *     checked_in_count: ?int,
     *     message: string,
     *     http_code: int
     * }
     */
    public function checkIn(
        array $staffUser,
        ?int $ticketId = null,
        ?string $ticketCode = null,
        ?int $eventId = null,
        ?DateTimeImmutable $now = null
    ): array {
        if (!in_array($staffUser['role'] ?? '', ['organiser', 'admin'], true)) {
            return $this->error(403, 'Only organisers or administrators can check in attendees.');
        }

        $ticket = null;
        if ($ticketId !== null && $ticketId > 0) {
            $ticket = $this->checkins->findTicketById($ticketId);
        } elseif ($ticketCode !== null && trim($ticketCode) !== '') {
            $ticket = $this->checkins->findTicketByCode($ticketCode, $eventId);
        } else {
            return $this->error(400, 'Please provide a ticket ID or ticket code.');
        }

        if ($ticket === null) {
            return $this->error(404, 'No matching ticket was found.');
        }

        if ($eventId !== null && (int) $ticket['event_id'] !== $eventId) {
            return $this->error(404, 'Ticket does not belong to the selected event.');
        }

        if (($staffUser['role'] ?? '') !== 'admin' && (int) $ticket['organiser_id'] !== (int) ($staffUser['id'] ?? 0)) {
            return $this->error(403, 'You can only check in attendees for your own events.');
        }

        if ($ticket['ticket_status'] !== 'confirmed') {
            return $this->error(400, 'Only confirmed tickets can be checked in.');
        }

        $resolvedTicketId = (int) $ticket['ticket_id'];
        $resolvedEventId = (int) $ticket['event_id'];

        if (!empty($ticket['checked_in_at'])) {
            return $this->duplicateResponse($ticket, (string) $ticket['checked_in_at'], $resolvedEventId);
        }

        $nowStr = ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s');

        try {
            $this->checkins->create($resolvedTicketId, (int) $staffUser['id'], $nowStr);
        } catch (PDOException $e) {
            // Handle concurrent check-in race caught by UNIQUE(ticket_id)
            $existing = $this->checkins->findByTicketId($resolvedTicketId);
            if ($existing !== null) {
                return $this->duplicateResponse($ticket, (string) $existing['checked_in_at'], $resolvedEventId);
            }
            return $this->error(500, 'Database error while recording check-in.');
        }

        return [
            'ok' => true,
            'already_checked_in' => false,
            'ticket_id' => $resolvedTicketId,
            'ticket_code' => (string) $ticket['ticket_code'],
            'attendee_name' => (string) $ticket['attendee_name'],
            'checked_in_at' => $nowStr,
            'checked_in_count' => $this->checkins->countCheckedInForEvent($resolvedEventId),
            'message' => $ticket['attendee_name'] . ' checked in successfully.',
            'http_code' => 200,
        ];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array<string, mixed>
     */
    private function duplicateResponse(array $ticket, string $originalTime, int $eventId): array
    {
        return [
            'ok' => false,
            'already_checked_in' => true,
            'ticket_id' => (int) $ticket['ticket_id'],
            'ticket_code' => (string) $ticket['ticket_code'],
            'attendee_name' => (string) $ticket['attendee_name'],
            'checked_in_at' => $originalTime,
            'checked_in_count' => $this->checkins->countCheckedInForEvent($eventId),
            'message' => 'Already checked in at ' . $originalTime . '.',
            'http_code' => 409,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(int $httpCode, string $message): array
    {
        return [
            'ok' => false,
            'already_checked_in' => false,
            'ticket_id' => null,
            'ticket_code' => null,
            'attendee_name' => null,
            'checked_in_at' => null,
            'checked_in_count' => null,
            'message' => $message,
            'http_code' => $httpCode,
        ];
    }
}
