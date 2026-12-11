<?php

declare(strict_types=1);

namespace SeatPass\Services;

use DateTimeImmutable;
use PDO;
use SeatPass\Models\Ticket;
use Throwable;

/**
 * Enforces seat limits, one-per-user active spots, and transactional FIFO waitlist promotion.
 */
final class RegistrationService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Ticket $tickets
    ) {
    }

    /**
     * Registers a user for an event (Confirmed if seats remain, otherwise Waitlisted).
     *
     * @return array{ok: bool, status: ?string, ticket_code: ?string, message: string, http_code: int}
     */
    public function register(int $userId, int $eventId, ?DateTimeImmutable $now = null): array
    {
        $now = $now ?? new DateTimeImmutable();
        $nowStr = $now->format('Y-m-d H:i:s');

        try {
            $this->pdo->beginTransaction();

            $event = $this->lockEvent($eventId);
            if ($event === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'status' => null, 'ticket_code' => null, 'message' => 'Event not found.', 'http_code' => 404];
            }

            if ($event['status'] !== 'open') {
                $this->pdo->rollBack();
                return ['ok' => false, 'status' => null, 'ticket_code' => null, 'message' => 'Registrations are closed for this event.', 'http_code' => 400];
            }

            if (!$this->isBeforeEventStart($event, $now)) {
                $this->pdo->rollBack();
                return ['ok' => false, 'status' => null, 'ticket_code' => null, 'message' => 'Registration has ended because this event already started.', 'http_code' => 400];
            }

            if ($this->tickets->findActiveForUserAndEvent($userId, $eventId) !== null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'status' => null, 'ticket_code' => null, 'message' => 'You already hold an active ticket or waitlist spot for this event.', 'http_code' => 409];
            }

            $confirmedCount = $this->tickets->countConfirmedForEvent($eventId);
            $seatLimit = (int) $event['seat_limit'];

            if ($confirmedCount < $seatLimit) {
                $ticketCode = $this->generateUniqueTicketCode();
                $this->tickets->createConfirmed($eventId, $userId, $ticketCode, $nowStr);
                $this->pdo->commit();

                return [
                    'ok' => true,
                    'status' => 'confirmed',
                    'ticket_code' => $ticketCode,
                    'message' => 'Seat confirmed! Your QR ticket has been added to My Tickets.',
                    'http_code' => 200,
                ];
            }

            $this->tickets->createWaitlisted($eventId, $userId, $nowStr);
            $this->pdo->commit();

            return [
                'ok' => true,
                'status' => 'waitlisted',
                'ticket_code' => null,
                'message' => 'This event is currently full. You have been added to the waitlist in order.',
                'http_code' => 200,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return [
                'ok' => false,
                'status' => null,
                'ticket_code' => null,
                'message' => 'Unable to complete registration right now. Please try again.',
                'http_code' => 500,
            ];
        }
    }

    /**
     * Cancels an active ticket or waitlist spot and promotes the next waitlisted user if applicable.
     *
     * @return array{ok: bool, promoted: bool, message: string, http_code: int}
     */
    public function cancel(int $userId, int $ticketId, ?DateTimeImmutable $now = null): array
    {
        $now = $now ?? new DateTimeImmutable();
        $nowStr = $now->format('Y-m-d H:i:s');

        try {
            $this->pdo->beginTransaction();

            $ticket = $this->tickets->findById($ticketId);
            if ($ticket === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'promoted' => false, 'message' => 'Ticket not found.', 'http_code' => 404];
            }

            if ((int) $ticket['user_id'] !== $userId) {
                $this->pdo->rollBack();
                return ['ok' => false, 'promoted' => false, 'message' => 'You can only cancel your own registrations.', 'http_code' => 403];
            }

            if (!in_array($ticket['status'], ['confirmed', 'waitlisted'], true)) {
                $this->pdo->rollBack();
                return ['ok' => false, 'promoted' => false, 'message' => 'This registration is already cancelled.', 'http_code' => 409];
            }

            $eventId = (int) $ticket['event_id'];
            $event = $this->lockEvent($eventId);
            if ($event === null || !$this->isBeforeEventStart($event, $now)) {
                $this->pdo->rollBack();
                return ['ok' => false, 'promoted' => false, 'message' => 'Tickets cannot be cancelled after the event has started.', 'http_code' => 400];
            }

            $wasConfirmed = $ticket['status'] === 'confirmed';
            $this->tickets->markCancelled($ticketId, $nowStr);

            $promoted = false;
            if ($wasConfirmed) {
                $nextWaitlisted = $this->tickets->findNextWaitlisted($eventId);
                if ($nextWaitlisted !== null) {
                    $newCode = $this->generateUniqueTicketCode();
                    $this->tickets->promoteToConfirmed((int) $nextWaitlisted['id'], $newCode, $nowStr);
                    $promoted = true;
                }
            }

            $this->pdo->commit();

            return [
                'ok' => true,
                'promoted' => $promoted,
                'message' => $wasConfirmed
                    ? 'Your ticket has been cancelled.'
                    : 'You have been removed from the waitlist.',
                'http_code' => 200,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return [
                'ok' => false,
                'promoted' => false,
                'message' => 'Unable to cancel registration right now. Please try again.',
                'http_code' => 500,
            ];
        }
    }

    /**
     * Locks the event row on MySQL (FOR UPDATE) to prevent concurrent overselling.
     *
     * @return array<string, mixed>|null
     */
    private function lockEvent(int $eventId): ?array
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = 'SELECT id, seat_limit, status, event_date, event_time FROM events WHERE id = ?';
        if ($driver === 'mysql') {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$eventId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * @param array<string, mixed> $event
     */
    private function isBeforeEventStart(array $event, DateTimeImmutable $now): bool
    {
        $eventStartStr = $event['event_date'] . ' ' . $event['event_time'];
        $eventStart = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $eventStartStr)
            ?: new DateTimeImmutable($eventStartStr);

        return $eventStart > $now;
    }

    private function generateUniqueTicketCode(): string
    {
        do {
            $code = 'SP-' . strtoupper(bin2hex(random_bytes(4)));
        } while ($this->tickets->ticketCodeExists($code));

        return $code;
    }
}
